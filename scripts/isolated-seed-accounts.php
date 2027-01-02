<?php
// Creates synthetic owner + sales test accounts in the ISOLATED database only.
// Run: $env:DB_DATABASE='black_white_cu03_isolated_20261231'; php scripts/isolated-seed-accounts.php <outfile>
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = config('database.connections.'.config('database.default').'.database');
if ($db !== 'black_white_cu03_isolated_20261231') {
    fwrite(STDERR, "REFUSING: connected database is not the isolated schema.\n");
    exit(1);
}

$out = $argv[1] ?? null;
$lines = ["Isolated DB: {$db}", 'Login URL: http://127.0.0.1:9000/a', ''];
foreach ([['qa_owner', 'QA Owner', 'owner'], ['qa_sales', 'QA Sales', 'employee']] as [$username, $name, $type]) {
    $password = 'Qa#'.Illuminate\Support\Str::random(14).'9a';
    $user = App\Models\User::where('username', $username)->first() ?? new App\Models\User;
    $user->forceFill([
        'name' => $name,
        'username' => $username,
        'password' => $password,
        'account_type' => $type,
        'active' => true,
        'must_change_password' => false,
        'permissions' => $type === 'employee' ? ['catalog.manage_products', 'catalog.publish', 'catalog.export_products', 'orders.view'] : null,
    ])->save();
    $lines[] = "{$type}: username={$username} password={$password}";
}
file_put_contents($out, implode(PHP_EOL, $lines).PHP_EOL);
echo "Accounts written to credentials file (not printed).\n";
