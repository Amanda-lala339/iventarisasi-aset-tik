<?php

namespace App\Http\Controllers;

use App\Models\Subnet;
use App\Models\ServerIp;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class IpManagementController extends Controller
{
    public function index(Request $request)
    {
        // 1. Ambil semua subnet untuk dropdown
        $subnets = Subnet::orderBy('name')->get();

        // 2. Tentukan subnet yang dipilih
        //    - Jika URL membawa ?subnet_id (termasuk string kosong = "Semua Subnet") → pakai dari URL
        //    - Jika tidak ada di URL (user baru masuk dari menu) → pakai dari session terakhir
        if ($request->has('subnet_id')) {
            $selectedSubnetId = $request->input('subnet_id') ?: null;
        } else {
            $selectedSubnetId = session('ip_mgmt_subnet_id');
        }

        $selectedSubnet = $selectedSubnetId
            ? $subnets->firstWhere('id', $selectedSubnetId)
            : null;

        // 3. Simpan pilihan terakhir ke session (agar "diingat" saat user kembali)
        session(['ip_mgmt_subnet_id' => $selectedSubnet?->id]);

        // 4. Filter Status — pola yang sama: URL prioritas, fallback ke session
        if ($request->has('status')) {
            $statusFilter = $request->input('status') ?: 'Semua';
        } else {
            $statusFilter = session('ip_mgmt_status', 'Semua');
        }
        session(['ip_mgmt_status' => $statusFilter]);

        // 5. Filter Search — pola yang sama
        if ($request->has('search')) {
            $search = $request->input('search');
        } else {
            $search = session('ip_mgmt_search', '');
        }
        session(['ip_mgmt_search' => $search]);

        // 6. Bangun daftar IP
        $ipList = [];
        $usedCount = 0;
        $emptyCount = 0;
        $totalIps = 0;
        $start = 0;
        $end = 0;

        if ($selectedSubnet) {
            // Ambil semua IP yang sudah terpakai di subnet ini beserta relasi servernya
            $usedIps = ServerIp::where('subnet_id', $selectedSubnet->id)
                ->with('server:id,name')
                ->get()
                ->keyBy('ip_address');

            $usedCount = $usedIps->count();

            // Generate daftar IP berdasarkan start_ip dan end_ip dari subnet
            $start = ip2long($selectedSubnet->start_ip);
            $end = ip2long($selectedSubnet->end_ip);
            $totalIps = ($end - $start) + 1;
            $emptyCount = $totalIps - $usedCount;

            for ($i = $start; $i <= $end; $i++) {
                $ipStr = long2ip($i);
                $isUsed = $usedIps->has($ipStr);

                $ipList[] = [
                    'ip_address'  => $ipStr,
                    'status'      => $isUsed ? 'Terpakai' : 'Kosong',
                    'type'        => $isUsed ? $usedIps[$ipStr]->type : '-',
                    'server_id'   => $isUsed ? $usedIps[$ipStr]->server_id : null,
                    'server_name' => $isUsed ? $usedIps[$ipStr]->server->name : '-',
                ];
            }
        }

        // 7. Terapkan filter status
        if ($statusFilter !== 'Semua') {
            $ipList = array_values(array_filter($ipList, fn($ip) => $ip['status'] === $statusFilter));
        }

        // 8. Terapkan filter pencarian
        if ($search) {
            $ipList = array_values(array_filter($ipList, fn($ip) => str_contains($ip['ip_address'], $search)));
        }

        // 9. Pagination manual untuk array
        $perPage = 20;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $currentItems = array_slice($ipList, ($currentPage - 1) * $perPage, $perPage);

        $paginatedIps = new LengthAwarePaginator(
            $currentItems,
            count($ipList),
            $perPage,
            $currentPage,
            [
                'path'  => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(), // Pertahankan filter saat pindah halaman
            ]
        );

        return view('ip-management', [
            'subnets'        => $subnets,
            'selectedSubnet' => $selectedSubnet,
            'ips'            => $paginatedIps,
            'stats'          => [
                'total' => $totalIps,
                'used'  => $usedCount,
                'empty' => $emptyCount,
            ],
            'filters' => [
                'status' => $statusFilter,
                'search' => $search,
            ],
        ]);
    }
}