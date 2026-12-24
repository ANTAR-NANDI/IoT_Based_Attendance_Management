@extends('layouts.master')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div><h1 class="text-2xl font-bold">Routine Demo Data Export</h1><p class="mt-1 text-sm text-slate-600">Department ও তারিখ নির্বাচন করে বিদ্যমান রুটিন Excel-এ ডাউনলোড করুন।</p></div>
    <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900"><strong>সাপ্তাহিক সারাংশ:</strong> একই দিন, সময়, শিক্ষক, বিষয়, room ও অন্যান্য তথ্যের রুটিন এক row-তে থাকবে। শুধু In Time ও Out Time পরিবর্তন করে <strong>Import Routine</strong> page-এ upload করুন; export-এর একই Department ও date range নির্বাচন করতে হবে। বিদ্যমান ক্লাসের সময় update হবে, বাদ থাকা তারিখে নতুন ক্লাস তৈরি হবে না। অন্য column অপরিবর্তিত রাখুন। <strong>তারিখভিত্তিক তালিকা:</strong> প্রতিটি ক্লাস আলাদা row ও Assignment ID-সহ থাকবে। শুধু active/hold regular class থাকবে; cancelled ও makeup class বাদ। সর্বোচ্চ ৫,০০০টি dated record থেকে export হবে।</div>
    <form method="GET" action="{{ route('roster.assignments.excel.download') }}" class="rounded-xl border bg-white p-6">
        @include('roster.assignments._data-filters')
        <div class="mt-4 max-w-md"><label for="export-format" class="block text-sm font-semibold">Excel format</label><select id="export-format" name="export_format" class="mt-1 w-full rounded border p-2"><option value="weekly">সাপ্তাহিক সারাংশ — একই রুটিন এক row</option><option value="dated">তারিখভিত্তিক তালিকা — প্রতিটি ক্লাস আলাদা row</option></select></div>
        <button class="mt-5 rounded-lg bg-blue-700 px-5 py-2 text-white">Download routine Excel</button>
    </form>
</div>
@endsection
