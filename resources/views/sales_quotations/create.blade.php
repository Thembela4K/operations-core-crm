@extends('layouts.app')

@section('content')
    @include('sales_quotations.form', ['editing' => false])
@endsection
