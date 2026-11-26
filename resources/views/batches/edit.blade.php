@extends('layouts.master')

@section('content')

<div class="w-full max-w-none">

    <div class="bg-white rounded-xl shadow-lg overflow-hidden">

        <!-- Header -->
        <div class="bg-slate-800 text-white px-6 py-4 flex items-center justify-between">

            <h2 class="text-lg font-semibold">
                Edit Batch
            </h2>

            <a href="{{ route('batches.index') }}"
               class="px-5 py-2 bg-slate-700 rounded-lg hover:bg-slate-800">
                ← Back
            </a>

        </div>

        @if ($errors->any())

            <div class="m-6 rounded-lg border border-red-300 bg-red-50 p-4">

                <ul class="list-disc ml-5 text-red-600">

                    @foreach ($errors->all() as $error)

                        <li>{{ $error }}</li>

                    @endforeach

                </ul>

            </div>

        @endif

        <form action="{{ route('batches.update', $batch->BatchID) }}"
              method="POST">

            @csrf
            @method('PUT')

            <div class="p-8">
                <div class="grid grid-cols-1 gap-6 md:grid-cols-2">

                    <div>
                        <label class="block font-semibold mb-2">Department</label>
                        <select name="DepartmentID" required class="w-full border rounded-lg px-4 py-2">
                            <option value="">Select Department</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->DepartmentID }}" @selected(old('DepartmentID', $batch->DepartmentID) == $department->DepartmentID)>{{ $department->DepartmentName }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Existing batches cannot be moved between departments.</p>
                    </div>

                    <!-- Batch Name -->
                    <div>

                        <label class="block font-semibold mb-2">
                            Batch Name
                        </label>

                        <input
                            type="text"
                            name="BatchName"
                            value="{{ old('BatchName', $batch->BatchName) }}"
                            required
                            class="w-full border rounded-lg px-4 py-2">

                    </div>

                </div>

            </div>

            <!-- Buttons -->
            <div class="flex justify-end gap-3 border-t border-slate-200 px-8 py-6">
                <a href="{{ route('batches.index') }}"
                   class="px-6 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600">
                    Cancel
                </a>
                <button type="submit"
                        class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    Update Batch
                </button>
            </div>

        </form>

    </div>

</div>

@endsection
