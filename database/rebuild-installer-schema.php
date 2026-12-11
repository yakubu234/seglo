<?php

// Rebuild the installer DDL from the checked-in migrations and database references.
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
$tables = $models = $files = [];
chdir($root);
exec('rg --files -g "*.php" app Modules database laravel-payments', $paths, $status);
if ($status !== 0) {
    throw new RuntimeException('Could not inventory PHP source files with ripgrep.');
}
foreach ($paths as $path) {
    $files[$path] = file_get_contents($path);
}
$add = static function ($table, $column, $cast = '') use (&$tables) {
    if (preg_match('/^[a-z][a-z0-9_]*$/', $table) && preg_match('/^[a-z][a-z0-9_]*$/', $column)) {
        $tables[$table][$column] = $cast ?: ($tables[$table][$column] ?? '');
    }
};

foreach ($files as $path => $source) {
    if (!preg_match('~[/\\\\]Models[/\\\\]~', $path)
        || !preg_match('/\bclass\s+(\w+)\s+extends\s+(\w+)/', $source, $class)
        || str_ends_with($class[1], 'Stub')) {
        continue;
    }
    preg_match('/\$table\s*=\s*[\x27"](\w+)/', $source, $match);
    $table = $match[1] ?? Str::snake(Str::pluralStudly($class[1]));
    $models[$class[1]] = $table;
    $add($table, 'id');
    if (!preg_match('/\$timestamps\s*=\s*false/', $source)) {
        $add($table, 'created_at');
        $add($table, 'updated_at');
    }
    if (preg_match('/\$fillable\s*=\s*\[(.*?)\];/s', $source, $fields)) {
        preg_match_all('/[\x27"](\w+)[\x27"]/', $fields[1], $columns);
        foreach ($columns[1] as $column) {
            $add($table, $column);
        }
    }
    if (preg_match('/(?:\$casts\s*=\s*|function casts\(\)[^{]*\{\s*return\s*)\[(.*?)\];/s', $source, $casts)) {
        preg_match_all('/[\x27"](\w+)[\x27"]\s*=>\s*[\x27"]([\w:]+)[\x27"]/', $casts[1], $pairs, PREG_SET_ORDER);
        foreach ($pairs as [, $column, $cast]) {
            $add($table, $column, $cast);
        }
    }
    preg_match_all('/function\s+(\w+)\s*\([^)]*\)[^{]*\{\s*return\s+\$this->belongsTo\([^,)]+(?:,\s*[\x27"](\w+)[\x27"])?/', $source, $keys, PREG_SET_ORDER);
    foreach ($keys as $key) {
        $add($table, $key[2] ?? Str::snake($key[1]) . '_id');
    }
}

foreach ($files as $source) {
    preg_match_all('/(?:\bDB::table|->(?:from|(?:left|right|cross)?join))\(\s*[\x27"](\w+)(?:\s+(?:as\s+)?(\w+))?[\x27"]/i', $source, $refs, PREG_SET_ORDER);
    $aliases = [];
    foreach ($refs as $ref) {
        $table = $ref[1];
        $add($table, 'id');
        $alias = $ref[2] ?? $table;
        $aliases[$alias][$table] = true;
    }
    foreach ($tables as $table => $_) {
        if (str_contains($source, "$table.")) {
            $aliases[$table][$table] = true;
        }
    }
    foreach ($aliases as $alias => $targets) {
        if (count($targets) !== 1) {
            continue;
        }
        preg_match_all('/\b' . preg_quote($alias, '/') . '\.(\w+)\b/', $source, $columns);
        foreach ($columns[1] as $column) {
            $add(array_key_first($targets), $column);
        }
    }

    preg_match_all('/(?:\bDB::table\(\s*[\x27"](\w+)[\x27"]\)|\b(\w+)::(?:query\(\)|where\(|create\(|insert\(|firstOrCreate\(|updateOrCreate\())([^;]{0,2600})/s', $source, $chains, PREG_SET_ORDER);
    foreach ($chains as [, $literal, $model, $chain]) {
        $table = $literal ?: ($models[$model] ?? null);
        if (!$table) {
            continue;
        }
        $head = preg_split('/->(?:leftJoin|rightJoin|join|from|whereHas|with|orWhereHas)\(/i', $chain, 2)[0];
        preg_match_all('/(?:->(?:where\w*|orWhere\w*|orderBy\w*|groupBy|sum|min|max|pluck|value|increment|decrement)\(\s*|\A)\s*[\x27"](\w+)[\x27"](?=\s*[,)\]])/i', $head, $columns);
        foreach ($columns[1] as $column) {
            $add($table, $column);
        }
        if (preg_match('/\A\s*\[|->(?:insert|update|create|updateOrInsert)\(\s*\[/s', $head)) {
            preg_match_all('/[\x27"](\w+)[\x27"]\s*=>/', $head, $keys);
            foreach ($keys[1] as $column) {
                $add($table, $column);
            }
        }
    }

    preg_match_all('/[\x27"](?:exists|unique):(\w+),(\w+)/', $source, $rules, PREG_SET_ORDER);
    foreach ($rules as [, $table, $column]) {
        $add($table, $column);
    }
}

$add('customers', 'is_installment_customer');
$add('installment_sale_details', 'paid_status');
$add('incomes', 'reference_no');
$add('incomes', 'note');
$add('expenses', 'reference_no');
$add('expenses', 'note');
$add('delivery_partners', 'del_status');
$add('delivery_partners', 'active_status');
$add('delivery_partners', 'partner_name');
$add('delivery_partners', 'partner_code');
$add('delivery_partners', 'description');
$add('ecommerce_delivery_areas', 'user_id');
$add('ecommerce_delivery_areas', 'description');
$add('ecommerce_delivery_areas', 'status');
$add('ecommerce_delivery_areas', 'del_status');
$add('ecommerce_delivery_partners', 'company_id');
$add('ecommerce_delivery_partners', 'user_id');
$add('ecommerce_delivery_partners', 'name');
$add('ecommerce_delivery_partners', 'description');
$add('ecommerce_delivery_partners', 'status');
$add('ecommerce_delivery_partners', 'del_status');
$add('ecommerce_featured_products', 'company_id', 'integer');
$add('ecommerce_featured_products', 'user_id', 'integer');
$add('ecommerce_featured_products', 'sort_id', 'integer');
$add('ecommerce_featured_products', 'status');
$add('ecommerce_featured_products', 'del_status');
$add('ecommerce_home_categories', 'company_id', 'integer');
$add('ecommerce_home_categories', 'user_id', 'integer');
$add('ecommerce_home_categories', 'sort_id', 'integer');
$add('ecommerce_home_categories', 'status');
$add('ecommerce_home_categories', 'del_status');
$add('ecommerce_home_categories', 'title');
$add('ecommerce_home_categories', 'image');
$add('ecommerce_new_trends', 'company_id', 'integer');
$add('ecommerce_new_trends', 'user_id', 'integer');
$add('ecommerce_new_trends', 'sort_id', 'integer');
$add('ecommerce_new_trends', 'status');
$add('ecommerce_new_trends', 'del_status');
$add('ecommerce_popular_brands', 'company_id', 'integer');
$add('ecommerce_popular_brands', 'user_id', 'integer');
$add('ecommerce_popular_brands', 'sort_id', 'integer');
$add('ecommerce_popular_brands', 'status');
$add('ecommerce_popular_brands', 'del_status');
$add('ecommerce_popular_brands', 'image');
$add('ecommerce_popular_products', 'company_id', 'integer');
$add('ecommerce_popular_products', 'user_id', 'integer');
$add('ecommerce_popular_products', 'sort_id', 'integer');
$add('ecommerce_popular_products', 'status');
$add('ecommerce_popular_products', 'del_status');
$add('multiple_currencies', 'conversion_rate');
$add('payment_methods', 'current_balance');
$add('printers', 'title');

// Payloads assembled in services and passed through repository variables.
$payloads = [
    'Modules/Stock/app/Services/TransferService.php' => ['transferData' => 'transfers', 'detailData' => 'transfer_details'],
    'Modules/Stock/app/Services/DamageService.php' => ['damageData' => 'damages', 'detailData' => 'damage_details'],
    'Modules/Sale/app/Services/SaleReturnService.php' => ['saleReturnData' => 'sale_returns', 'itemData' => 'sale_return_details'],
    'Modules/Purchase/app/Services/PurchaseReturnService.php' => ['purchaseReturnData' => 'purchase_returns', 'itemData' => 'purchase_return_details'],
];
foreach ($payloads as $path => $mappings) {
    $source = file_get_contents($path);
    foreach ($mappings as $variable => $table) {
        preg_match_all('/\$' . $variable . '\s*=\s*\[(.*?)\n\s*\];/s', $source, $arrays);
        foreach ($arrays[1] as $array) {
            preg_match_all('/^\s*[\x27"](\w+)[\x27"]\s*=>/m', $array, $keys);
            foreach ($keys[1] as $column) {
                $add($table, $column);
            }
        }
    }
}

function columnType(string $column, string $cast): string
{
    return match (true) {
        $column === 'is_installment_customer' => "ENUM('Yes', 'No') NOT NULL DEFAULT 'No'",
        $column === 'paid_status' => "ENUM('Unpaid', 'Paid', 'Partial') NOT NULL DEFAULT 'Unpaid'",
        $column === 'current_balance' => 'DECIMAL(20,6) NOT NULL DEFAULT 0',
        $column === 'conversion_rate' => 'DECIMAL(20,6) NULL',
        $column === 'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
        $column === 'del_status' => "VARCHAR(24) NOT NULL DEFAULT 'Live'",
        $column === 'active_status' => "VARCHAR(24) NOT NULL DEFAULT 'Active'",
        $cast === 'date' || $column === 'date' => 'DATE NULL',
        $column === 'deleted_at', str_ends_with($column, '_at'), in_array($cast, ['datetime', 'immutable_datetime']) => 'DATETIME NULL',
        in_array($cast, ['array', 'object', 'json', 'collection']) => 'LONGTEXT NULL',
        $cast === 'boolean' => 'TINYINT(1) NULL',
        str_starts_with($cast, 'decimal'), in_array($cast, ['float', 'double', 'real']) => 'DECIMAL(20,6) NULL',
        $column === 'outlet_id' => 'VARCHAR(255) NULL',
        in_array($cast, ['integer', 'int']), str_ends_with($column, '_id') => 'BIGINT NULL',
        preg_match('/(?:^|_)(quantity|qty|price|amount|total|subtotal|cost|discount|balance|rate|salary|commission|profit)(?:$|_)/', $column)
            && !preg_match('/(?:type|mode|code|status|method|name|reason|date|permission|string|information)/', $column) => 'DECIMAL(20,6) NULL',
        preg_match('/description|address|notes|payload|xml|signature|details|information|content|_json|^white_label$/', $column) => 'LONGTEXT NULL',
        default => 'VARCHAR(255) NULL',
    };
}

function identifier(string $name): string
{
    return chr(96) . $name . chr(96);
}

$connection = DB::connection('mysql');
config(['permission.cache.store' => 'array']);
$queries = $connection->pretend(static function () use ($root) {
    foreach (glob("$root/database/migrations/*.php") as $path) {
        (require $path)->up();
    }
});
$sql = ["-- Seglo POS schema reconstructed from checked-in source.",
    "-- Laravel migration DDL is preserved. Module DDL is inferred.",
    "SET NAMES utf8mb4;",
    "CREATE TABLE migrations (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) NOT NULL, batch INT NOT NULL) ENGINE=InnoDB;"];
foreach (glob("$root/database/migrations/*.php") as $path) {
    $sql[] = "INSERT INTO migrations (migration, batch) VALUES ('" . basename($path, '.php') . "', 1);";
}
$native = [];
foreach ($queries as $query) {
    $ddl = $query['query'];
    if (preg_match('/^create table \x60(\w+)\x60/i', $ddl, $match)) {
        preg_match_all('/(?:\(|,\s*)\x60(\w+)\x60\s+\w+/', $ddl, $columns);
        $native[$match[1]] = $columns[1];
    }
    if (preg_match('/^(create|alter) table/i', $ddl)) {
        $sql[] = $ddl . ';';
    }
}
ksort($tables);
foreach ($tables as $table => $columns) {
    if (str_starts_with($table, 'view_')) {
        continue;
    }
    $definitions = [];
    foreach ($columns as $column => $cast) {
        if (in_array($column, $native[$table] ?? [], true)) {
            continue;
        }
        $definitions[] = identifier($column) . ' ' . columnType($column, $cast);
    }
    if (!$definitions) {
        continue;
    }
    $name = identifier($table);
    if (isset($native[$table])) {
        $sql[] = "ALTER TABLE $name ADD COLUMN " . implode(",\n  ADD COLUMN ", $definitions) . ';';
    } else {
        $sql[] = "CREATE TABLE $name (\n  " . implode(",\n  ", $definitions)
            . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
    }
}

$viewFile = "$root/database/recovered-stock-views.sql";
if (is_file($viewFile)) {
    $sql[] = file_get_contents($viewFile);
}

if (!in_array('--schema-only', $argv, true)) {
    $mysql = config('database.connections.mysql');
    $scratch = 'pos_schema_check_' . bin2hex(random_bytes(6));
    $server = new mysqli($mysql['host'], $mysql['username'], $mysql['password'], '', (int) $mysql['port']);
    $server->query('CREATE DATABASE ' . identifier($scratch) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    try {
        $server->select_db($scratch);
        $server->multi_query(implode("\n\n", $sql));
        while ($server->more_results()) {
            $server->next_result();
        }

        config(['database.connections.mysql.database' => $scratch, 'database.default' => 'mysql']);
        DB::purge('mysql');
        $exitCode = Illuminate\Support\Facades\Artisan::call('db:seed', ['--database' => 'mysql', '--force' => true]);
        if ($exitCode !== 0) {
            throw new RuntimeException('Starter seeders failed: ' . Illuminate\Support\Facades\Artisan::output());
        }

        foreach (['users', 'companies', 'roles', 'permissions', 'role_has_permissions',
            'model_has_roles', 'states', 'time_zones', 'outlets', 'customers', 'payment_methods'] as $table) {
            $rows = DB::table($table)->get();
            if ($rows->isEmpty()) {
                throw new RuntimeException("Expected starter rows in $table.");
            }
            $columns = implode(', ', array_map('identifier', array_keys((array) $rows->first())));
            foreach ($rows as $row) {
                $values = array_map(
                    static fn ($value) => $value === null ? 'NULL' : "CONVERT(X'" . bin2hex((string) $value) . "' USING utf8mb4)",
                    (array) $row
                );
                $sql[] = 'INSERT INTO ' . identifier($table) . " ($columns) VALUES (" . implode(', ', $values) . ');';
            }
        }
        $server->select_db($scratch);
        $server->query('START TRANSACTION');
        $server->query("INSERT INTO set_opening_stocks (item_id, outlet_id, stock_quantity) VALUES (1, '1', 10)");
        $server->query("INSERT INTO transfer_details (item_id, from_outlet_id, to_outlet_id, quantity_amount, status) VALUES (1, 1, 2, 3, '3')");
        $balances = $server->query('SELECT outlet_id, SUM(stock_quantity) AS quantity FROM view_stock_detail2 GROUP BY outlet_id ORDER BY outlet_id')
            ->fetch_all(MYSQLI_ASSOC);
        $server->rollback();
        if (array_map('floatval', array_column($balances, 'quantity')) !== [7.0, 3.0]) {
            throw new RuntimeException('Stock view did not balance a received transfer.');
        }

        // Replay the final artifact in another empty schema, as the installer does.
        $replay = $scratch . '_replay';
        $server->query('CREATE DATABASE ' . identifier($replay) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        try {
            $server->select_db($replay);
            $server->multi_query(implode("\n\n", $sql));
            while ($server->more_results()) {
                $server->next_result();
            }
            $admin = $server->query('SELECT id FROM users WHERE id = 1')->fetch_assoc();
            if (!$admin) {
                throw new RuntimeException('Exported SQL did not restore the starter administrator.');
            }
        } finally {
            $server->query('DROP DATABASE ' . identifier($replay));
        }
        echo "Scratch import, starter seeders, stock transfer and exported SQL replay passed.\n";
    } finally {
        DB::disconnect('mysql');
        $server->query('DROP DATABASE ' . identifier($scratch));
        $server->close();
    }
}

$out = "$root/storage/app/install/database.sql";
if (!is_dir(dirname($out))) {
    mkdir(dirname($out), 0775, true);
}
file_put_contents($out, implode("\n\n", $sql) . "\n");
echo count($tables) . " source-referenced tables or views inventoried.\n";
