@push('style')
    <link rel="stylesheet" href="{{ asset('assets/theme/work.css') . '?v=' . @filemtime(public_path('assets/theme/work.css')) }}">
@endpush
@push("script")
    <script>document.body.dataset.showsWork = "";</script>
    <script src="{{ asset('assets/theme/work.js') . '?v=' . @filemtime(public_path('assets/theme/work.js')) }}"></script>
@endpush
