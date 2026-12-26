<?php

// Authoring/test fixture only: does not query or change the application's database.
require __DIR__.'/../../vendor/autoload.php';
require __DIR__.'/../../tests/Support/AttendanceFixture.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
Illuminate\Support\Facades\DB::purge();
Carbon\Carbon::setTestNow('2026-11-15 09:15:00');
view()->share('errors', new Illuminate\Support\ViewErrorBag);
request()->setRouteResolver(fn () => Illuminate\Support\Facades\Route::getRoutes()->getByName('absensi.index'));
$dir = storage_path('framework/testing/attendance-fixtures');
Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
$manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
foreach (['before', 'after', 'break', 'returned', 'complete', 'many', 'long', 'no-branch', 'error-outfit', 'error-closing'] as $state) {
    $data = Tests\Support\AttendanceFixture::data(match ($state) {
        'error-outfit' => 'before','error-closing' => 'after',default => $state
    });
    $errors = new Illuminate\Support\ViewErrorBag;
    if (str_starts_with($state, 'error-')) {
        $errors->put('default', new Illuminate\Support\MessageBag([$state === 'error-outfit' ? 'photo_outfit' : 'foto.0' => 'File contoh tidak valid. Pilih kembali foto yang sesuai.']));
    }
    view()->share('errors', $errors);
    Illuminate\Support\Facades\Auth::setUser($data['user']);
    $html = view('attendance.index', $data)->render();
    $html = preg_replace('~<script[^>]+src="https?://[^\"]+"[^>]*></script>~', '', $html);
    $html = preg_replace('~<link[^>]+href="https?://[^\"]+"[^>]*>~', '', $html);
    $html = preg_replace('~https?://[^/\"\s]+/(build/|assets/)~', '/$1', $html);
    $html = str_replace('</head>', '<link rel="stylesheet" href="/build/'.$manifest['resources/css/app.css']['file'].'"><script type="module" src="/build/'.$manifest['resources/js/app.js']['file'].'"></script></head>', $html);
    file_put_contents($dir.'/'.$state.'.html', $html);
}
Carbon\Carbon::setTestNow();
echo 'Attendance fixtures rendered with unsaved example models.'.PHP_EOL;
