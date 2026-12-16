{{-- Poppins (the site's heading font). Two families, because the PDF engine knows only normal and
     bold: "Poppins" = Regular + SemiBold (as bold), "Poppins Medium" = Medium. $fonts: a folder URL
     (web page) or a file path (PDF; forward slashes, so Windows paths work too), see
     CertificateService::viewData(). --}}
@php($fontUrl = fn (string $file) => str_replace('\\', '/', $fonts)."/{$file}")
<style>
    @font-face { font-family: 'Poppins'; font-weight: normal; font-style: normal; src: url('{{ $fontUrl('Poppins-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Poppins'; font-weight: bold; font-style: normal; src: url('{{ $fontUrl('Poppins-SemiBold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Poppins Medium'; font-weight: normal; font-style: normal; src: url('{{ $fontUrl('Poppins-Medium.ttf') }}') format('truetype'); }
</style>
