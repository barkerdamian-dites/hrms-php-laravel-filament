{{-- A Word document drawn in the browser. Shown inside a frame so its styles stay out of the page around it. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $document['name'] }}</title>
    @vite(['resources/js/docx-viewer.js'])
    <style>
        body { margin: 0; background: #e7e5e4; font-family: ui-sans-serif, system-ui, sans-serif; }
        #docx-status { padding: 2rem; text-align: center; color: #57534e; font-size: .875rem; }
        .docx-wrapper { background: transparent !important; padding: 12px !important; }
        .docx-wrapper > section.docx { margin-bottom: 12px !important; }
    </style>
</head>
<body>
    <p id="docx-status" role="status">Loading document…</p>
    <div id="docx-viewer" data-url="{{ route('careers.document', [$jobPosition, $document['file']]) }}"></div>
</body>
</html>
