@extends('layouts.master')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Room Setup</h1><p class="text-sm text-slate-500">Each room can store its own ZKT device for automatic routine attendance.</p></div>
        <div class="flex gap-3"><a href="{{ route('roster.locations.import.create') }}" class="rounded-lg bg-emerald-700 px-5 py-2 text-white">Import Excel</a><a href="{{ route('roster.locations.create') }}" class="rounded-lg bg-indigo-600 px-5 py-2 text-white">+ Add room</a></div>
    </div>
    <form method="GET" action="{{ route('roster.locations.index') }}" class="flex flex-wrap gap-3 rounded-xl border bg-white p-4">
        <label class="sr-only" for="room-search">Search rooms</label>
        <input id="room-search" name="search" value="{{ $search }}" placeholder="Search room, type, device, IP or serial number" class="min-w-0 flex-1 rounded border p-2">
        <input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="direction" value="{{ $direction }}">
        <button class="rounded bg-indigo-600 px-4 py-2 text-white">Search</button>
        <a href="{{ route('roster.locations.index') }}" class="rounded bg-slate-600 px-4 py-2 text-white">Reset</a>
    </form>
    <div class="overflow-x-auto rounded-xl border bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-100 text-left"><tr>
                @foreach(['room' => 'Room', 'type' => 'Type', 'device' => 'ZKT device', 'status' => 'Status'] as $column => $label)
                    <th class="p-3" @if($sort === $column) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                        <a class="inline-flex items-center gap-1 hover:text-indigo-700" href="{{ route('roster.locations.index', ['search' => $search, 'sort' => $column, 'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc']) }}">{{ $label }} <span aria-hidden="true">{{ $sort === $column ? ($direction === 'asc' ? '▲' : '▼') : '↕' }}</span></a>
                    </th>
                @endforeach
                <th class="p-3"><span class="sr-only">Actions</span></th>
            </tr></thead>
            <tbody>@forelse($locations as $location)<tr class="border-t"><td class="p-3 font-medium">{{ $location->LocationName }}</td><td class="p-3">{{ $location->LocationType ?: '—' }}</td><td class="p-3">{{ $location->DeviceName ?: 'No device' }}@if($location->IPAddress)<div class="text-xs text-slate-500">{{ $location->IPAddress }}</div>@endif</td><td class="p-3">{{ $location->Status ? 'Active' : 'Inactive' }}</td><td class="p-3 text-right"><a class="text-indigo-600" href="{{ route('roster.locations.edit',$location->RosterLocationID) }}">Edit</a></td></tr>@empty<tr><td colspan="5" class="p-8 text-center text-slate-500">{{ $search !== '' ? 'No rooms match your search.' : 'No rooms yet.' }}</td></tr>@endforelse</tbody>
        </table>
    </div>
    {{ $locations->links() }}
</div>
@endsection
