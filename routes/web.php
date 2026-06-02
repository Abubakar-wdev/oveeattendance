use App\Services\ZKTecoService;

Route::get('/zk-test', function (ZKTecoService $zk) {
    $connected = $zk->testConnection();
    
    if ($connected) {
        $info = $zk->getDeviceInfo();
        return response()->json([
            'status' => '✅ Connected!',
            'device' => $info,
        ]);
    }

    return response()->json([
        'status' => '❌ Connection failed',
        'ip'     => config('services.zkteco.ip'),
        'port'   => config('services.zkteco.port'),
    ]);
});