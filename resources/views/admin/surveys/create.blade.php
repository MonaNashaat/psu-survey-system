@extends('layouts.admin', ['pageTitle' => 'إنشاء استبيان جديد'])

@section('content')
    @include('admin.surveys.form', ['survey' => null])
@endsection
