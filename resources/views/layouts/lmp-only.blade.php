<!DOCTYPE html>
<html lang="en">
<head>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    @include('layouts.shared/title-meta', ['title' => $title])
    @yield('css')
    @include('layouts.shared/head-css', ['mode' => $mode ?? '', 'demo' => $demo ?? ''])
    <style>
        /* The page markup stays in the DOM for its script, but only the LMP view is shown. */
        body.lmp-only { background: #fff; }
        body.lmp-only .lmp-only-page { visibility: hidden; height: 0; overflow: hidden; }
        body.lmp-only #lmpModal,
        body.lmp-only .modal.show,
        body.lmp-only .toast-container,
        body.lmp-only .lmp-text-preview-overlay:not([hidden]) { visibility: visible; }
        body.lmp-only #lmpModal { display: block !important; opacity: 1 !important; }
        body.lmp-only #lmpModal .modal-dialog { height: 100% !important; }
        body.lmp-only #lmpModal .modal-content { height: 100% !important; border: 0; }
        body.lmp-only .modal-backdrop { display: none; }
    </style>
</head>
<body class="lmp-only">
    <div class="lmp-only-page">
        @yield('content')
    </div>
    @include('layouts.shared/footer-scripts')
    <script src="{{ asset('js/lmp-modal-sp.js') }}"></script>
    <script src="{{ asset('js/image-hover-preview.js') }}?v=20261124f"></script>
    @vite(['resources/js/layout.js', 'resources/js/main.js'])
@include('partials.analytics-top-scroll')
</body>
</html>
