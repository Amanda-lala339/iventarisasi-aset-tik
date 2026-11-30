<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Server;
use App\Models\Subdomain;
use App\Models\Subnet;
use App\Models\ServerIp;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index()
    {
        // Helper: query aset per kode kategori
        $assetsByCategory = fn (string $code) =>
            Asset::whereHas('category', fn ($q) => $q->where('code', $code));

        // Jumlah aset per kategori (hanya count, tanpa filter kolom tambahan)
        $dataInfoCount  = $assetsByCategory('DI')->count();
        $softwareCount  = $assetsByCategory('PL')->count();
        $hardwareCount  = $assetsByCategory('PK')->count();
        $supportCount   = $assetsByCategory('SP')->count();
        $personnelCount = $assetsByCategory('PS')->count();

        // Total seluruh aset
        $totalAssets = Asset::count();

        // Server type distribution
        $serverTypes = Server::selectRaw('type, COUNT(*) as count')
            ->groupBy('type')
            ->get()
            ->pluck('count', 'type')
            ->toArray();

        // OS distribution
        $osDistribution = Server::selectRaw('os, COUNT(*) as count')
            ->groupBy('os')
            ->get()
            ->mapWithKeys(fn ($item) => [$item->os => $item->count])
            ->toArray();
        $totalOs = array_sum($osDistribution);
        $osPercentages = $totalOs > 0
            ? array_map(fn ($count) => round(($count / $totalOs) * 100), $osDistribution)
            : [];

        $servers = Server::with('ips')->orderBy('created_at', 'desc')->take(8)->get();
        $serverCount = Server::count();

        $subdomains = Subdomain::with(['server', 'ips'])->orderBy('created_at', 'desc')->take(8)->get();
        $subdomainCount = Subdomain::count();

        // Riwayat aktivitas terbaru
        $recentActivities = Activity::with('causer')->latest()->take(6)->get();

        // Rasio ketersediaan IP global
        $totalCapacity = 0;
        $totalUsed = 0;
        foreach (Subnet::all() as $subnet) {
            $start = ip2long($subnet->start_ip);
            $end = ip2long($subnet->end_ip);
            if ($start !== false && $end !== false && $end >= $start) {
                $totalCapacity += ($end - $start) + 1;
            }
            $totalUsed += ServerIp::where('subnet_id', $subnet->id)->count();
        }
        $totalEmpty = max($totalCapacity - $totalUsed, 0);
        $ipAvailabilityData = [
            'empty'            => $totalEmpty,
            'used'             => $totalUsed,
            'percentAvailable' => $totalCapacity > 0 ? round(($totalEmpty / $totalCapacity) * 100, 1) : 0,
        ];

        return view('dashboard', compact(
            'totalAssets',
            'dataInfoCount', 'softwareCount', 'hardwareCount', 'supportCount', 'personnelCount',
            'serverTypes', 'osDistribution', 'osPercentages',
            'servers', 'serverCount',
            'subdomains', 'subdomainCount',
            'recentActivities',
            'ipAvailabilityData'
        ));
    }
}