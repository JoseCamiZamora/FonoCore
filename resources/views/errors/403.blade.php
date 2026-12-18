@extends('errors.layout')
@section('codigo', '403')
@section('titulo', 'No tiene permiso para ver esto')
@section('mensaje')
    {{ ($motivo = trim((string) ($exception?->getMessage() ?? ''))) !== '' && $motivo !== 'This action is unauthorized.' ? $motivo.' ' : '' }}Si cree que debería tener acceso, pídaselo al administrador.
@endsection
