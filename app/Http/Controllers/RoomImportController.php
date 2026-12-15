<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class RoomImportController extends Controller
{
    private const HEADERS = ['Room Name', 'Type', 'Description', 'Room Status', 'Device Name', 'IP Address', 'Terminal Serial Number', 'Device Status'];

    public function create() { return view('roster.locations.import'); }

    public function template()
    {
        $rooms = DB::table('tblRosterLocation as l')->leftJoin('tblDevice as d', 'd.DeviceID', '=', 'l.DeviceID')
            ->orderBy('l.LocationName')->get(['l.LocationName', 'l.LocationType', 'l.Description', 'l.Status', 'd.DeviceName', 'd.IPAddress', 'd.SerialNo', 'd.Status as DeviceStatus']);
        $rows = [];
        foreach ($rooms as $room) $rows[] = [$room->LocationName, $room->LocationType, $room->Description, $room->Status ? 'Active' : 'Inactive', $room->DeviceName, $room->IPAddress, $room->SerialNo, $room->DeviceStatus === null ? '' : ($room->DeviceStatus ? 'Active' : 'Inactive')];
        if (!class_exists(ZipArchive::class)) abort(500, 'Excel template downloads need the PHP ZIP extension.');
        $path = tempnam(storage_path('app'), 'room-template-');
        if ($path === false) throw new \RuntimeException('The Excel template could not be prepared.');
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('The Excel template could not be created.');
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Room Import" sheetId="1" r:id="rId1"/><sheet name="Existing Rooms" sheetId="2" r:id="rId2"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E78"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheet([], true));
            $zip->addFromString('xl/worksheets/sheet2.xml', $this->sheet($rows, false));
            $zip->close();
            return response()->streamDownload(function () use ($path) { try { readfile($path); } finally { if (file_exists($path)) unlink($path); } }, 'room-import-template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
        } catch (\Throwable $exception) { if (file_exists($path)) unlink($path); throw $exception; }
    }

    private function sheet(array $rows, bool $input): string
    {
        $rows = [self::HEADERS, ...$rows]; $xml = '';
        foreach ($rows as $index => $row) {
            $number = $index + 1; $cells = '';
            foreach ($row as $column => $value) {
                $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) ($value ?? '')) ?? '';
                $cells .= '<c r="'.chr(65 + $column).$number.'" s="'.($index === 0 ? 1 : 0).'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8').'</t></is></c>';
            }
            $xml .= '<row r="'.$number.'">'.$cells.'</row>';
        }
        $validations = $input ? '<dataValidations count="2"><dataValidation type="list" allowBlank="1" sqref="D2:D5001"><formula1>"Active,Inactive"</formula1></dataValidation><dataValidation type="list" allowBlank="1" sqref="H2:H5001"><formula1>"Active,Inactive"</formula1></dataValidation></dataValidations>' : '';
        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="8" width="25" customWidth="1" style="0"/></cols><sheetData>'.$xml.'</sheetData><autoFilter ref="A1:H'.max(1, count($rows)).'"/>'.$validations.'</worksheet>';
    }

    public function store(Request $request, RoutineImportController $reader)
    {
        $request->validate(['room_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'extensions:xlsx,csv', 'max:5120']]);
        try {
            $file = $request->file('room_file'); $extension = strtolower($file->getClientOriginalExtension());
            $rows = $reader->readRows($file->getPathname(), $extension, true);
            if ($extension === 'csv' && $rows) $rows = array_combine(range(1, count($rows)), $rows);
            [$added, $updated] = DB::transaction(function () use ($rows) {
                DB::table('tblRosterLocation')->orderBy('RosterLocationID')->lockForUpdate()->get();
                DB::table('tblDevice')->orderBy('DeviceID')->lockForUpdate()->get();
                [$rooms] = $this->resolveRows($rows);
                $added = 0; $updated = 0;
                foreach ($rooms as $room) {
                    $line = $room['_line']; unset($room['_line']);
                    try {
                        $deviceId = $room['_device_id']; $roomId = $room['_room_id'];
                        if ($room['device_name'] !== '') {
                            $deviceData = ['DeviceName' => $room['device_name'], 'IPAddress' => $room['ip'], 'SerialNo' => $room['serial'] ?: null, 'Status' => $room['device_status'], 'updated_at' => now()];
                            if ($deviceId !== null) DB::table('tblDevice')->where('DeviceID', $deviceId)->update($deviceData);
                            else $deviceId = DB::table('tblDevice')->insertGetId($deviceData + ['RoomID' => null, 'created_at' => now()]);
                        }
                        $data = ['LocationName' => $room['name'], 'LocationType' => $room['type'] ?: null, 'Description' => $room['description'] ?: null, 'Status' => $room['status'], 'DeviceID' => $deviceId, 'updated_at' => now()];
                        if ($roomId !== null) { DB::table('tblRosterLocation')->where('RosterLocationID', $roomId)->update($data); $updated++; }
                        else { DB::table('tblRosterLocation')->insert($data + ['created_at' => now()]); $added++; }
                    } catch (QueryException $exception) {
                        report($exception);
                        throw new \RuntimeException("Row {$line}: the database could not save this room or device. Check its name and serial number or contact the administrator.", 0, $exception);
                    }
                }
                return [$added, $updated];
            });
        } catch (\RuntimeException $exception) { return back()->withErrors(['room_file' => $exception->getMessage()]); }
        $message = $added.' room(s) added; '.$updated.' updated.';
        return redirect()->route('roster.locations.index')->with('success', $message);
    }

    private function resolveRows(array $rows): array
    {
        $headers = $rows[1] ?? [];
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($value) => mb_strtolower(trim(str_replace('*', '', (string) $value))), $headers);
        if (!in_array('room name', $headers, true) || count(array_unique($headers)) !== count($headers)) throw new \RuntimeException('Use the downloaded template with a Room Name column and no duplicate column names.');
        $allRooms = DB::table('tblRosterLocation')->get(['RosterLocationID', 'LocationName', 'DeviceID']);
        $allDevices = DB::table('tblDevice')->get(['DeviceID', 'IPAddress', 'SerialNo']);
        $names = $allRooms->groupBy(fn ($r) => mb_strtolower(trim($r->LocationName)));
        $roomsByDevice = $allRooms->filter(fn ($r) => $r->DeviceID !== null)->groupBy('DeviceID');
        $ips = $allDevices->filter(fn ($d) => filled($d->IPAddress) && $this->ipKey(trim($d->IPAddress)) !== null)->groupBy(fn ($d) => $this->ipKey(trim($d->IPAddress)));
        $serials = $allDevices->filter(fn ($d) => filled($d->SerialNo))->groupBy(fn ($d) => mb_strtolower(trim($d->SerialNo)));
        $seenNames = []; $seenIps = []; $seenSerials = []; $seenRooms = []; $seenDevices = [];
        $result = []; $count = 0;
        foreach ($rows as $line => $row) {
            if ($line === 1 || !array_filter($row, fn ($v) => trim((string) ($v ?? '')) !== '')) continue;
            if (++$count > 5000) throw new \RuntimeException('A file may contain at most 5,000 data rows.');
            $data = []; foreach ($headers as $i => $header) if ($header !== '') $data[$header] = trim((string) ($row[$i] ?? ''));
            $name = $data['room name'] ?? ''; $type = $data['type'] ?? ''; $description = $data['description'] ?? '';
            $device = $data['device name'] ?? ''; $ip = $data['ip address'] ?? ''; $serial = $data['terminal serial number'] ?? '';
            if ($name === '') throw new \RuntimeException("Row {$line}: Room Name is required.");
            if (mb_strlen($name) > 120 || mb_strlen($type) > 50 || mb_strlen($description) > 255 || mb_strlen($device) > 100 || mb_strlen($serial) > 100) throw new \RuntimeException("Row {$line}: a field exceeds its maximum length.");
            $ipKey = $ip === '' ? null : $this->ipKey($ip);
            if ($ip !== '' && $ipKey === null) throw new \RuntimeException("Row {$line}: IP Address is invalid.");
            if (($device !== '' || $ip !== '' || $serial !== '') && ($device === '' || $ip === '')) throw new \RuntimeException("Row {$line}: Device Name and IP Address are required when adding a ZKT device.");
            $roomStatus = $this->status($data['room status'] ?? '', $line, 'Room Status');
            $deviceStatus = $this->status($data['device status'] ?? '', $line, 'Device Status');
            $nameKey = mb_strtolower($name); $serialKey = mb_strtolower($serial);
            if (isset($seenNames[$nameKey]) || ($ipKey !== null && isset($seenIps[$ipKey])) || ($serial !== '' && isset($seenSerials[$serialKey]))) throw new \RuntimeException("Row {$line}: Room Name, IP address or serial number is repeated in the file. No rooms were imported.");
            $nameMatches = $names->get($nameKey, collect()); $ipMatches = $ipKey === null ? collect() : $ips->get($ipKey, collect());
            if ($nameMatches->count() > 1 || $ipMatches->count() > 1) throw new \RuntimeException("Row {$line}: Room Name or IP address matches multiple existing records. Resolve the duplicates before importing.");
            $nameRoom = $nameMatches->first(); $ipDevice = $ipMatches->first();
            $ipRooms = $ipDevice ? $roomsByDevice->get($ipDevice->DeviceID, collect()) : collect();
            if ($ipRooms->count() > 1) throw new \RuntimeException("Row {$line}: this IP address is shared by multiple rooms; update it manually.");
            $ipRoom = $ipRooms->first();
            if ($nameRoom && $ipRoom && (int) $nameRoom->RosterLocationID !== (int) $ipRoom->RosterLocationID) throw new \RuntimeException("Row {$line}: Room Name and IP address belong to different rooms. No rooms were imported.");
            $targetRoom = $nameRoom ?? $ipRoom;
            if ($targetRoom && $ipDevice && $targetRoom->DeviceID !== null && (int) $targetRoom->DeviceID !== (int) $ipDevice->DeviceID) throw new \RuntimeException("Row {$line}: the room and IP belong to different devices. Update the device mapping manually.");
            $deviceId = $ipDevice?->DeviceID ?? $targetRoom?->DeviceID;
            if ($device !== '' && $deviceId !== null && $roomsByDevice->get($deviceId, collect())->count() > 1) throw new \RuntimeException("Row {$line}: this device is shared by multiple rooms; update it manually.");
            if ($serial !== '' && $serials->get($serialKey, collect())->contains(fn ($d) => (int) $d->DeviceID !== (int) $deviceId)) throw new \RuntimeException("Row {$line}: Terminal Serial Number '{$serial}' belongs to another device.");
            $roomId = $targetRoom?->RosterLocationID;
            if (($roomId !== null && isset($seenRooms[$roomId])) || ($deviceId !== null && isset($seenDevices[$deviceId]))) throw new \RuntimeException("Row {$line}: an earlier row already updates this room or device. No rooms were imported.");
            $seenNames[$nameKey] = true; if ($ipKey !== null) $seenIps[$ipKey] = true; if ($serial !== '') $seenSerials[$serialKey] = true; if ($roomId !== null) $seenRooms[$roomId] = true; if ($deviceId !== null) $seenDevices[$deviceId] = true;
            $result[] = ['_line' => $line, '_room_id' => $roomId, '_device_id' => $deviceId, 'name' => $name, 'type' => $type, 'description' => $description, 'status' => $roomStatus, 'device_name' => $device, 'ip' => $ip, 'serial' => $serial, 'device_status' => $deviceStatus];
        }
        if (!$count) throw new \RuntimeException('No room data rows were found.');
        return [$result, []];
    }

    private function ipKey(string $ip): ?string { $packed = @inet_pton($ip); return $packed === false ? null : bin2hex($packed); }
    private function status(string $value, int $line, string $label): int
    {
        $value = mb_strtolower(trim($value));
        if ($value === '' || $value === 'active' || $value === '1') return 1;
        if ($value === 'inactive' || $value === '0') return 0;
        throw new \RuntimeException("Row {$line}: {$label} must be Active or Inactive.");
    }
}
