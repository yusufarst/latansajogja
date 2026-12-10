@extends('documents.layout')
@section('title', 'Pemanasan font')
@section('content')
{{-- Rendered once at image build by `app:warm-fonts`, so the PDF fonts are installed before the first document. --}}
<p>Liberation Sans biasa: Latansa Jogja 0123456789 Rp 12.500</p>
<p><b>Liberation Sans tebal: Latansa Jogja 0123456789</b></p>
<p><i>Liberation Sans miring: Latansa Jogja 0123456789</i></p>
<p><b><i>Liberation Sans tebal miring: Latansa Jogja 0123456789</i></b></p>
<p style="font-family: 'DejaVu Sans'">DejaVu Sans biasa: Latansa Jogja ✓ ✕</p>
<p style="font-family: 'DejaVu Sans'"><b>DejaVu Sans tebal: Latansa Jogja ✓ ✕</b></p>
@endsection
