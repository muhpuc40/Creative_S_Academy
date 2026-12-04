<?php

namespace App\Support;

use App\Models\FileType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Muhpuc40\Chunkit\Models\ChunkedUpload;

/**
 * A finished chunkit upload (on chunkit's private disk) that a form sent as chunkit_upload_id.
 * Call inside a DB transaction: the row is locked, so one upload can't be attached twice.
 *
 * Uploads have an owner: none for the admin panel's (/chunkit routes), the student for a student's
 * own (api/v1/student/uploads). take() only finds an upload of the given owner, so an admin form
 * can't attach a student's upload and a student can't hand in anyone else's.
 */
class FinishedUpload
{
    private function __construct(public readonly ChunkedUpload $upload, public readonly FilesystemAdapter $disk) {}

    public static function take(string $uploadId, ?Model $owner = null): self
    {
        $upload = static::owned(ChunkedUpload::where('upload_id', $uploadId), $owner)->lockForUpdate()->first();

        if (! $upload || $upload->status !== ChunkedUpload::STATUS_COMPLETED || ! $upload->destination_path) {
            throw self::error('The uploaded file is not ready yet, or was already used. Upload it again.');
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(config('chunkit.final_disk'));
        $file = new self($upload, $disk);

        if (! $file->disk->exists($upload->destination_path)) {
            throw self::error('The uploaded file could not be found. Upload it again.');
        }

        return $file;
    }

    /**
     * Narrows a chunked_uploads query to one owner's uploads (null = the admin panel's, which have none).
     *
     * @param  Builder<ChunkedUpload>  $query
     * @return Builder<ChunkedUpload>
     */
    public static function owned(Builder $query, ?Model $owner): Builder
    {
        return $owner
            ? $query->where('owner_type', $owner->getMorphClass())->where('owner_id', $owner->getKey())
            : $query->whereNull('owner_type');
    }

    /** The original file name, as the uploader's computer had it. */
    public function name(): string
    {
        return $this->upload->original_name;
    }

    public function size(): int
    {
        return (int) $this->upload->total_bytes;
    }

    public function path(): string
    {
        return $this->upload->destination_path;
    }

    /** The real type, from the file's bytes (not what the browser claimed). */
    public function mime(): string
    {
        return (string) $this->disk->mimeType($this->path());
    }

    /** Refuses the file unless its name and size pass System > File types. */
    public function checkFileType(): void
    {
        if ($problem = FileType::problem($this->upload->original_name, (int) $this->upload->total_bytes)) {
            $this->reject($problem);
        }
    }

    /**
     * Moves the file to the private disk as $directory/{random}.{ext} and forgets the upload.
     * Returns the new path (for PrivateFile).
     */
    public function storeIn(string $directory): string
    {
        $ext = strtolower(pathinfo($this->upload->original_name, PATHINFO_EXTENSION));
        $path = $directory.'/'.Str::random(40).($ext !== '' ? ".{$ext}" : '');

        if (config('chunkit.final_disk') === PrivateFile::DISK) {
            $this->disk->move($this->path(), $path); // same disk: a rename, even for a 2 GB file
        } else {
            $stream = $this->disk->readStream($this->path());
            Storage::disk(PrivateFile::DISK)->writeStream($path, $stream);
            is_resource($stream) && fclose($stream);
        }

        $this->forget();

        return $path;
    }

    /**
     * Refuse the file: delete it, then fail the form with $message.
     * (The row stays, the transaction rolls back; the hourly chunkit:forget-unsaved-uploads job removes it.)
     */
    public function reject(string $message): never
    {
        $this->disk->deleteDirectory(dirname($this->path()));

        throw self::error($message);
    }

    /** Remove the leftover chunkit-done/{uuid} folder and the upload row (after the file was moved, or to drop it). */
    public function forget(): void
    {
        $this->disk->deleteDirectory(dirname($this->path()));
        $this->upload->delete();
    }

    private static function error(string $message): ValidationException
    {
        return ValidationException::withMessages(['chunkit_upload_id' => $message]);
    }
}
