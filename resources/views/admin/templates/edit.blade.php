@extends('layouts.admin', ['pageTitle' => 'تعديل القالب'])

@section('content')
    @include('admin.templates.form', ['template' => $template])
@endsection
