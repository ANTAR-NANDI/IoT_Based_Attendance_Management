<?php

namespace App\Http\Controllers;

use Exception;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HolidayController extends Controller
{
    public function index()
    {
        $holidays = DB::table('tblHolidaySetup')
            ->orderBy('id', 'DESC')
            ->paginate(10);
        $weeklyHolidayDays = collect(json_decode(
            DB::table('tblHolidaySetting')->where('id', 1)->value('WeeklyHolidayDays') ?? '[]',
            true
        ))->map(fn ($day) => (int) $day)->all();

        return view('holidays.index', compact('holidays', 'weeklyHolidayDays'));
    }

    public function updateWeeklySettings(Request $request)
    {
        $data = $request->validate([
            'WeeklyHolidayDays' => ['nullable', 'array'],
            'WeeklyHolidayDays.*' => ['integer', 'between:0,6'],
        ]);

        DB::table('tblHolidaySetting')->updateOrInsert(
            ['id' => 1],
            [
                'WeeklyHolidayDays' => json_encode(array_values(array_unique($data['WeeklyHolidayDays'] ?? []))),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return redirect()->route('holidays.index')->with('success', 'Weekly holiday settings updated successfully.');
    }

    public function create()
    {
        return view('holidays.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'HolidayName' => 'required',
            'holidaydate' => 'required|date',
            'to_date' => 'required|date|after_or_equal:holidaydate',
            'type' => 'required',
        ]);

        try {
            DB::transaction(function () use ($request) {
                $timestamp = now();
                $rows = [];
                foreach (CarbonPeriod::create($request->holidaydate, $request->to_date) as $date) {
                    $rows[] = [
                        'HolidayName' => $request->HolidayName,
                        'holidaydate' => $date->toDateString(),
                        'strDescription' => $request->strDescription,
                        'type' => $request->type,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                    if (count($rows) === 500) {
                        DB::table('tblHolidaySetup')->insert($rows);
                        $rows = [];
                    }
                }
                if (count($rows) === 1 && $request->holidaydate === $request->to_date) {
                    $request->attributes->set('activity_record_id', DB::table('tblHolidaySetup')->insertGetId($rows[0]));
                } elseif ($rows) {
                    DB::table('tblHolidaySetup')->insert($rows);
                }
            });

            return redirect()
                ->route($request->user()->hasPermission('holiday.view') ? 'holidays.index' : 'holidays.create')
                ->with('success', 'Holiday Added Successfully');
        } catch (Exception $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    public function edit($id)
    {
        $holiday = DB::table('tblHolidaySetup')
            ->where('id', $id)
            ->first();

        if (!$holiday) {
            abort(404);
        }

        return view('holidays.edit', compact('holiday'));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'HolidayName' => 'required',
            'holidaydate' => 'required|date',
            'type' => 'required',
        ]);

        try {
            $holiday = DB::table('tblHolidaySetup')
                ->where('id', $id)
                ->first();

            if (!$holiday) {
                return back()->with('error', 'Holiday not found');
            }

            DB::table('tblHolidaySetup')
                ->where('id', $id)
                ->update([
                    'HolidayName' => $request->HolidayName,
                    'holidaydate' => $request->holidaydate,
                    'strDescription' => $request->strDescription,
                    'type' => $request->type,
                    'updated_at' => now(),
                ]);

            return redirect()
                ->route('holidays.index')
                ->with('success', 'Holiday Updated Successfully');
        } catch (Exception $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            DB::table('tblHolidaySetup')
                ->where('id', $id)
                ->delete();

            return redirect()
                ->route('holidays.index')
                ->with('success', 'Holiday Deleted Successfully');
        } catch (Exception $e) {
            return redirect()
                ->route('holidays.index')
                ->with('error', 'Unable to delete Holiday.');
        }
    }
}
