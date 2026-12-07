@php($letterhead = public_path('images/document-letterhead.png'))
@if(is_file($letterhead))
    <img data-document-letterhead src="data:image/png;base64,{{ base64_encode(file_get_contents($letterhead)) }}"
         alt="Datamatics Eswatini letterhead" style="display:block; width:{{ $letterheadWidth ?? '100%' }}; height:auto; margin:0 0 12px; background:#fff;">
@endif
