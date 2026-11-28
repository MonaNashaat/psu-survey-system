@extends('layouts.admin', ['pageTitle' => 'تعديل الاستبيان'])

@section('content')
    @include('admin.surveys.form', ['survey' => $survey])
@endsection
