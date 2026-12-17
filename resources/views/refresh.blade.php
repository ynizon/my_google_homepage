@extends('layouts.empty')

@section('content')
    document.getElementById('refresh_pictures').innerText = '';
    document.getElementById('refresh_error').innerText = '{{ $nbFiles == 0 ? 'Aucune photo dans le dossier' : '' }}';
@endsection
