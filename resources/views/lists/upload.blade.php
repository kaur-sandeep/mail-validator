@extends('layouts.app')

@section('title', 'Upload a list')
@section('section', 'Upload a list')
@section('content')
<div class="mb-4"><p class="eyebrow mb-2">Bulk verification</p><h1 class="page-title h2 mb-1">Upload an email list</h1><p class="text-secondary mb-0">CSV, XLSX, XLS, or one email per line in TXT. Files stay in private application storage.</p></div>
<section class="content-panel p-3 p-md-4" style="max-width: 780px">
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
    <form method="POST" action="{{ route('lists.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="mb-3"><label class="form-label" for="name">List name <span class="text-secondary">(optional)</span></label><input class="form-control" id="name" name="name" value="{{ old('name') }}" maxlength="120"></div>
        <div class="mb-4"><label class="form-label" for="file">Spreadsheet or text file</label><input class="form-control" id="file" name="file" type="file" accept=".csv,.xlsx,.xls,.txt" required><div class="form-text">Maximum upload size: {{ number_format(config('verification.upload_max_kilobytes') / 1024) }} MB.</div></div>
        <button class="btn btn-primary" type="submit">Upload privately</button>
    </form>
</section>
@endsection