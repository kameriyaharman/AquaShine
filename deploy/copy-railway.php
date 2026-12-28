<?php
// One-time copy of the Railway shop into this database: php deploy/copy-railway.php HOST PORT
// Asks for the MySQL password without showing it. Only reads from Railway. Replaces what is in this database.
require __DIR__.'/../vendor/autoload.php';
(require __DIR__.'/../bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

$old = 'https://aquashine-production.up.railway.app';
if (DB::table('settings')->where('key', 'moved_from_railway')->exists() && ! in_array('--again', $argv)) exit("ALREADY COPIED. Add --again to replace this database once more.\n");
[$host, $port] = [$argv[1] ?? exit("Give HOST and PORT\n"), $argv[2] ?? 3306];
if (! ($pass = getenv('SRC_PASS'))) {
    echo 'Paste the Railway MySQL password (it stays hidden) and press Enter: ';
    shell_exec('stty -echo < /dev/tty'); $pass = trim(fgets(STDIN)); shell_exec('stty echo < /dev/tty'); echo "\n";
}
try {
    $src = new PDO("mysql:host=$host;port=$port;dbname=".(getenv('SRC_DB') ?: 'railway').';charset=utf8mb4', getenv('SRC_USER') ?: 'root', $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 20, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) { exit('COULD NOT CONNECT: '.$e->getMessage()."\n"); }
$skip = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'login_otps', 'password_reset_tokens'];
$src->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
$tables = array_diff($src->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), $skip);
foreach ($tables as $t) Schema::hasTable($t) || exit("TABLE MISSING HERE: $t. Nothing copied.\n");
Schema::disableForeignKeyConstraints();
DB::statement("SET SESSION sql_mode=CONCAT(@@sql_mode, ',NO_AUTO_VALUE_ON_ZERO')");
$bad = 0; $total = 0;
DB::transaction(function () use ($src, $tables, &$bad, &$total) {
    foreach ($tables as $t) {
        $cols = array_flip(Schema::getColumnListing($t));
        DB::table($t)->delete();
        $rows = array_map(fn ($r) => array_intersect_key($r, $cols), $src->query("SELECT * FROM `$t`")->fetchAll());
        foreach (array_chunk($rows, 200) as $c) DB::table($t)->insert($c);
        $n = DB::table($t)->count();
        $total += $n; $n === count($rows) || $bad++;
        printf("%-26s %d%s\n", $t, $n, $n === count($rows) ? '' : ' MISMATCH, Railway has '.count($rows));
    }
    if ($bad) throw new RuntimeException('Row counts differ, nothing was changed.');
});
Schema::enableForeignKeyConstraints();
// This value is locked with Railway's APP_KEY and can't be opened here.
if (DB::table('settings')->where('key', 'wa_token')->where('value', '!=', '')->update(['value' => ''])) echo "NOTE: enter the WhatsApp Cloud API token again in Settings\n";

$get = function (string $url) { $b = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 40]])); return $b === false || $b === '' ? null : $b; };
$ok = $miss = 0;
foreach (DB::table('photos')->get() as $p) {
    if (Storage::exists($p->path)) { $ok++; continue; }
    $tok = $p->photoable_type === App\Models\JobSheet::class ? DB::table('job_sheets')->where('id', $p->photoable_id)->value('public_token') : null;
    $b = $tok ? $get("$old/api/public/bill/$tok/photos/$p->id") : null;
    $b ? Storage::put($p->path, $b) && $ok++ : $miss++;
}
foreach (['logo' => ['logo.png', 'logo-wide.jpg'], 'photo' => ['photo-wide.jpg']] as $kind => $files) {
    if ((string) DB::table('settings')->where('key', 'image_'.$kind)->value('value') === '') continue;
    foreach ($files as $f) { $b = $get("$old/shop/$f"); $b ? Storage::put("shop/$f", $b) && $ok++ : $miss++; }
}
$selfies = DB::table('attendances')->whereNotNull('in_selfie')->count() + DB::table('attendances')->whereNotNull('out_selfie')->count();
DB::table('settings')->updateOrInsert(['key' => 'moved_from_railway'], ['value' => date('Y-m-d H:i')]);
Illuminate\Support\Facades\Artisan::call('cache:clear');
echo "COPY_DONE rows=$total photos=$ok photos_missing=$miss selfies_not_copied=$selfies\n";
