{{-- The student's details (Add page and Profile tab). $student: null when adding. --}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-admin.input name="name" label="Name" :value="$student?->name" required />
    <x-admin.select name="gender" label="Gender" :value="$student?->gender">
        <option value="">—</option>
        <option value="male">Male</option>
        <option value="female">Female</option>
        <option value="other">Other</option>
    </x-admin.select>
    <x-admin.input name="email" label="Email" type="email" :value="$student?->email" required />
    <x-admin.input name="phone" label="Phone" :value="$student?->phone" placeholder="01712345678" required />
    <x-admin.input name="roll" label="Roll" :value="$student?->roll" hint="Optional" />
    <x-admin.input name="date_of_birth" label="Date of birth" type="date" :value="$student?->date_of_birth?->format('Y-m-d')" />
    <x-admin.input name="address" label="Address" :value="$student?->address" />
    @if ($student)
        <div class="flex items-center sm:pt-6">
            <x-admin.checkbox name="verified" label="Verified account" :checked="$student->verified_at !== null" />
        </div>
    @endif
</div>
