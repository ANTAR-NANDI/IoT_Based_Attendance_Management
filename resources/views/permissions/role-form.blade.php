@extends('layouts.master')
@section('content')
<div class="space-y-5"><h1 class="text-2xl font-bold">{{ $item ? 'Edit role' : 'Create role' }}</h1><form method="POST" action="{{ $item ? route('permissions.roles.update', $item->id) : route('permissions.roles.store') }}" class="space-y-5 rounded-xl border bg-white p-6">@csrf @if($item) @method('PUT') @endif
<div><label for="role-name" class="font-semibold">Role name</label><input id="role-name" name="name" required maxlength="100" value="{{ old('name', $item?->name) }}" class="mt-1 w-full rounded border p-2"></div>
@foreach($groups as $group => $permissions)<fieldset class="rounded border p-4"><legend class="px-2 font-semibold">{{ $group }}</legend><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">@foreach($permissions as $key => $label)<label><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, old('permissions', $selected), true))> {{ $label }}</label>@endforeach</div></fieldset>@endforeach
<div class="flex gap-3"><button class="rounded bg-green-600 px-5 py-2 text-white">Save role</button><a href="{{ route('permissions.index') }}" class="rounded bg-slate-600 px-5 py-2 text-white">Cancel</a></div></form></div>
@endsection
