<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->filtered($request);
        $items = $query->orderByDesc('id')->paginate(50)->withQueryString();
        $modules = DB::table('activity_logs')->distinct()->orderBy('module')->pluck('module');
        $actions = DB::table('activity_logs')->distinct()->orderBy('action')->pluck('action');
        return view('activity.index', compact('items', 'modules', 'actions'));
    }

    public function show(int $id)
    {
        return view('activity.show', ['item' => DB::table('activity_logs')->where('id', $id)->firstOrFail()]);
    }

    public function export(Request $request)
    {
        $query = $this->filtered($request);
        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Activity ID', 'User ID', 'User name', 'Module', 'Action', 'Status', 'Description', 'Record ID', 'Date / time', 'IP address', 'Before', 'After']);
            foreach ($query->orderBy('id')->cursor() as $item) {
                $values = [$item->id, $item->user_id, $item->user_name, $item->module, $item->action, $item->status, $item->description, $item->record_id, $item->created_at, $item->ip_address, $item->before_data, $item->after_data];
                fputcsv($output, array_map(function ($value) {
                    $value = (string) ($value ?? '');
                    return preg_match('/^[\t\r\n]|^[\s\x00-\x1f]*[=+\-@]/u', $value) ? "'".$value : $value;
                }, $values));
            }
            fclose($output);
        }, 'activity-log-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request)
    {
        $data = $request->validate([
            'user' => ['nullable', 'string', 'max:100'], 'module' => ['nullable', 'string', 'max:80'],
            'action' => ['nullable', 'string', 'max:50'], 'date' => ['nullable', 'date_format:Y-m-d'],
            'from_date' => ['nullable', 'date_format:Y-m-d'], 'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ]);
        $query = DB::table('activity_logs');
        if ($request->filled('user')) {
            $value = trim($data['user']);
            if (ctype_digit($value)) $query->where('user_id', $value);
            else $query->where('user_name', 'like', '%'.$value.'%');
        }
        if (!empty($data['module'])) $query->where('module', $data['module']);
        if (!empty($data['action'])) $query->where('action', $data['action']);
        if (!empty($data['date'])) {
            $date = Carbon::parse($data['date'])->startOfDay();
            $query->where('created_at', '>=', $date)->where('created_at', '<', $date->copy()->addDay());
        }
        if (!empty($data['from_date'])) $query->where('created_at', '>=', Carbon::parse($data['from_date'])->startOfDay());
        if (!empty($data['to_date'])) $query->where('created_at', '<', Carbon::parse($data['to_date'])->startOfDay()->addDay());
        return $query;
    }
}
