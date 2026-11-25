@extends('layouts.master')

@section('content')

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between">

        <div>
            <h1 class="text-2xl font-bold text-slate-800">
                Create Holiday
            </h1>

            <p class="text-sm text-slate-500">
                Add new holiday information
            </p>
        </div>

        <a href="{{ route('holidays.index') }}"
           class="bg-slate-600 hover:bg-slate-700 text-white px-4 py-2 rounded-lg shadow">

            Back

        </a>

    </div>

    {{-- Form Card --}}
    <div class="bg-white rounded-xl shadow border border-slate-200 p-6">

        <form action="{{ route('holidays.store') }}" method="POST" class="space-y-5">

            @csrf
            @if ($errors->any())
                <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif

            {{-- Holiday Name --}}
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">
                    Holiday Name
                </label>

                <input type="text"
                       name="HolidayName"
                       value="{{ old('HolidayName') }}"
                       class="w-full rounded-lg border border-slate-300 px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                       placeholder="Enter holiday name"
                       required>
            </div>

            {{-- Holiday Date --}}
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">
                    From Date
                </label>

                <input type="date"
                       name="holidaydate"
                       value="{{ old('holidaydate') }}"
                       class="w-full rounded-lg border border-slate-300 px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                       required>
            </div>

            <div>
                <label for="to-date" class="block text-sm font-medium text-slate-700 mb-1">To Date</label>
                <input id="to-date" type="date" name="to_date" value="{{ old('to_date') }}"
                       class="w-full rounded-lg border border-slate-300 px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
            </div>

            {{-- Type --}}
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">
                    Type
                </label>

                <select name="type"
                        class="w-full rounded-lg border border-slate-300 px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">

                    <option value="national" @selected(old('type') == 'national')>National</option>
                    <option value="company" @selected(old('type') == 'company')>Company</option>
                    <option value="optional" @selected(old('type') == 'optional')>Optional</option>

                </select>
            </div>

            {{-- Description --}}
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">
                    Description
                </label>

                <textarea name="strDescription"
                          rows="3"
                          class="w-full rounded-lg border border-slate-300 px-4 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                          placeholder="Enter description">{{ old('strDescription') }}</textarea>
            </div>

            {{-- Buttons --}}
            <div class="flex gap-3 pt-2">

                <button type="submit"
                        class="bg-green-600 hover:bg-green-700 text-white px-5 py-2 rounded-lg shadow">

                    Save Holiday

                </button>

                <a href="{{ route('holidays.index') }}"
                   class="bg-slate-500 hover:bg-slate-600 text-white px-5 py-2 rounded-lg shadow">

                    Cancel

                </a>

            </div>

        </form>

    </div>

</div>

@endsection
