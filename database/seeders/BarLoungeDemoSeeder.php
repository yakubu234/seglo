<?php

namespace Database\Seeders;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class BarLoungeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $companyId = (int) (getenv('DEMO_COMPANY_ID') ?: 1);
        $company = DB::table('companies')->where('id', $companyId)->first();
        $outlet = DB::table('outlets')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('id')->first();
        $admin = DB::table('users')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('id')->first();
        $cash = DB::table('payment_methods')->where('company_id', $companyId)->where('name', 'Cash')->where('del_status', 'Live')->first();

        if (!$company || !$outlet || !$admin || !$cash) {
            throw new RuntimeException('Run the POS starter seeders first, or set DEMO_COMPANY_ID to a company with an outlet, user and Cash method.');
        }

        $this->ensurePrintSettingColumns();

        DB::transaction(function () use ($companyId, $outlet, $admin, $cash) {
            // Serialize reruns for the same company.
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            $day = now('Africa/Lagos')->startOfDay();
            $date = $day->toDateString();
            $stamp = $day->copy()->setTime(18, 0)->toDateTimeString();
            $scope = ['company_id' => $companyId];
            $owned = $scope + ['user_id' => $admin->id, 'del_status' => 'Live'];
            $local = $owned + ['outlet_id' => $outlet->id];

            $save = static function (string $table, array $key, array $data = []) use ($stamp): int {
                $existing = DB::table($table)->where($key)->value('id');
                return $existing ? (int) $existing : (int) DB::table($table)->insertGetId(
                    $key + $data + ['created_at' => $stamp, 'updated_at' => $stamp]
                );
            };

            $annex = $save('outlets', $scope + ['outlet_code' => 'BL-DEMO-ANNEX'], $owned + [
                'outlet_name' => 'Demo Velvet Lounge Annex', 'address' => 'Demo venue, Lagos',
            ]);
            $counter = $save('counters', $scope + ['outlet_id' => $outlet->id, 'name' => 'Demo Main Bar Till'], [
                'del_status' => 'Live',
            ]);
            $staff = $save('users', $scope + ['email' => "lounge-staff-$companyId@example.test"], [
                'del_status' => 'Live',
                'name' => 'Tomi Adeyemi (Demo)', 'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT),
                'will_login' => 'No', 'outlet_id' => (string) $outlet->id, 'salary' => 150000,
            ]);
            $save('attendances', $scope + ['reference_no' => 'BL-DEMO-ATT-001'], $owned + [
                'employee_id' => $staff, 'date' => $date, 'in_time' => '16:00:00', 'out_time' => '23:00:00',
                'note' => 'Demo evening shift',
            ]);
            $save('employee_advance_payments', $scope + ['reference_no' => 'BL-DEMO-ADV-001'], $local + [
                'employee_id' => $staff, 'date' => $date, 'amount' => 10000, 'payment_method_id' => $cash->id,
                'note' => 'Demo staff advance',
            ]);
            $customer = $save('customers', $scope + ['email' => 'velvet-guest@example.test'], $owned + [
                'name' => 'Ada Okafor (Demo)', 'address' => 'Demo guest, Lagos',
            ]);
            $supplier = $save('suppliers', $scope + ['email' => 'velvet-supply@example.test'], $owned + [
                'name' => 'Lagos Beverage Supply (Demo)', 'contact_person' => 'Femi Demo',
                'opening_balance' => 0, 'payment_method_id' => $cash->id,
            ]);
            $unit = $save('units', $scope + ['unit_name' => 'Serving (Demo)'], $owned);
            $brand = $save('brands', $scope + ['name' => 'Velvet House (Demo)'], $owned);
            $rack = $save('racks', $scope + ['name' => 'Demo Back Bar'], $owned);
            $categories = [];
            foreach (['Beer & Cider', 'Cocktails', 'Zero Proof', 'Kitchen'] as $name) {
                $categories[$name] = $save('item_categories', $scope + ['name' => "$name (Demo)"], $owned);
            }

            $menu = [
                'LAGER' => ['House Lager', 'Beer & Cider', 1200, 2500, 48],
                'CIDER' => ['Apple Cider', 'Beer & Cider', 1500, 3200, 24],
                'MULE' => ['Lagos Mule', 'Cocktails', 2400, 6500, 30],
                'PUNCH' => ['Velvet Rum Punch', 'Cocktails', 2800, 7200, 24],
                'HIBISCUS' => ['Hibiscus Fizz', 'Zero Proof', 700, 2200, 36],
                'WATER' => ['Sparkling Water', 'Zero Proof', 500, 1500, 48],
                'SUYA' => ['Suya Chicken Skewers', 'Kitchen', 2300, 5500, 22],
                'FRIES' => ['Plantain Fries', 'Kitchen', 850, 2800, 28],
            ];
            $stockOutlets = [$outlet->id, $annex];
            $ojota = DB::table('outlets')->where($scope)
                ->where('outlet_name', 'Ojota Outlet')->where('del_status', 'Live')->value('id');
            if ($ojota !== null) {
                $stockOutlets[] = $ojota;
            }

            $items = [];
            foreach ($menu as $sku => [$name, $category, $cost, $price, $qty]) {
                $id = $save('items', $scope + ['code' => "BL-DEMO-$sku"], $owned + [
                    'name' => $name, 'type' => 'General_Product', 'category_id' => $categories[$category],
                    'brand_id' => $brand, 'rack_id' => $rack, 'supplier_id' => $supplier,
                    'purchase_unit_id' => $unit, 'sale_unit_id' => $unit, 'unit_type' => 1, 'conversion_rate' => 1,
                    'purchase_price' => $cost, 'last_purchase_price' => $cost, 'last_three_purchase_avg' => $cost,
                    'sale_price' => $price, 'whole_sale_price' => $price, 'alert_quantity' => 5,
                    'enable_disable_status' => 'Enable', 'parent_id' => 0,
                ]);
                $items[$sku] = $id;
                foreach (array_unique($stockOutlets) as $stockOutletId) {
                    $save('set_opening_stocks', $scope + [
                        'outlet_id' => $stockOutletId, 'item_id' => $id, 'item_description' => 'BL-DEMO opening stock',
                    ], $owned + [
                        'item_type' => 'General_Product', 'stock_quantity' => $qty,
                    ]);
                }
            }

            $purchaseDate = $day->copy()->subDays(3)->toDateString();
            $purchase = $save('purchases', $scope + ['reference_no' => 'BL-DEMO-PO-001'], $local + [
                'invoice_no' => 'BL-DEMO-SUP-001', 'supplier_id' => $supplier, 'date' => $purchaseDate,
                'grand_total' => 37200, 'paid' => 30000, 'due_amount' => 7200, 'note' => 'Demo beverage restock',
            ]);
            foreach (['LAGER' => 24, 'HIBISCUS' => 12] as $sku => $qty) {
                $cost = $menu[$sku][2];
                $save('purchase_details', ['purchase_id' => $purchase, 'item_id' => $items[$sku]], $local + [
                    'item_type' => 'General_Product', 'quantity_amount' => $qty, 'unit_price' => $cost, 'total' => $qty * $cost,
                ]);
            }
            $save('purchase_payments', ['purchase_id' => $purchase, 'payment_id' => $cash->id], $local + [
                'date' => $purchaseDate, 'amount' => 30000,
            ]);

            $transfer = $save('transfers', $scope + ['reference_no' => 'BL-DEMO-XFER-001'], $local + [
                'date' => $date, 'from_outlet_id' => $outlet->id, 'to_outlet_id' => $annex,
                'status' => 3, 'note_for_receiver' => 'Received by demo annex',
            ]);
            $save('transfer_details', ['transfer_id' => $transfer, 'item_id' => $items['CIDER']], $local + [
                'item_type' => 'General_Product', 'status' => 3, 'quantity_amount' => 6,
                'from_outlet_id' => $outlet->id, 'to_outlet_id' => $annex,
            ]);
            $damage = $save('damages', $scope + ['reference_no' => 'BL-DEMO-DMG-001'], $local + [
                'date' => $date, 'employee_id' => $staff, 'total_loss' => 1200, 'note' => 'Demo broken bottle',
            ]);
            $save('damage_details', ['damage_id' => $damage, 'item_id' => $items['LAGER']], $local + [
                'date' => $date, 'item_type' => 'General_Product', 'damage_quantity' => 1,
                'last_purchase_price' => 1200, 'loss_amount' => 1200, 'total_amount' => 1200,
            ]);

            $sales = [
                ['001', 3, ['LAGER' => 4, 'SUYA' => 2], 0, false],
                ['002', 1, ['MULE' => 2, 'FRIES' => 2], 5000, false],
                ['003', 0, ['HIBISCUS' => 2, 'FRIES' => 1], 0, true],
                ['004', 0, ['PUNCH' => 2, 'WATER' => 2, 'SUYA' => 1], 0, false],
            ];
            foreach ($sales as [$number, $daysAgo, $lines, $due, $online]) {
                $saleDate = $day->copy()->subDays($daysAgo);
                $saleTime = $saleDate->copy()->setTime(19, 30)->toDateTimeString();
                $total = 0;
                foreach ($lines as $sku => $qty) {
                    $total += $menu[$sku][3] * $qty;
                }
                $paid = $total - $due;
                $sale = $save('sales', $scope + ['sale_no' => "BL-DEMO-SALE-$number"], $local + [
                    'sale_date' => $saleDate->toDateString(), 'date_time' => $saleTime, 'order_time' => $saleTime,
                    'customer_id' => $customer, 'employee_id' => $staff, 'total_items' => count($lines),
                    'sub_total' => $total, 'sub_total_with_discount' => $total, 'total_payable' => $total, 'grand_total' => $total,
                    'paid_amount' => $paid, 'given_amount' => $paid, 'due_amount' => $due, 'vat' => 0,
                    'sale_vat_objects' => '[]', 'online_yes_no' => $online ? 'Yes' : 'No',
                    'order_status' => $online ? 'Delivered' : null, 'note' => 'Velvet Lounge demo check',
                ]);
                foreach ($lines as $sku => $qty) {
                    [, , $cost, $price] = $menu[$sku];
                    $save('sale_details', ['sales_id' => $sale, 'item_id' => $items[$sku]], $local + [
                        'qty' => $qty, 'item_type' => 'General_Product', 'purchase_price' => $cost,
                        'menu_unit_price' => $price, 'menu_price_without_discount' => $price * $qty,
                        'menu_price_with_discount' => $price * $qty, 'menu_taxes' => '[]',
                    ]);
                }
                $save('sale_payments', ['sale_id' => $sale, 'payment_id' => $cash->id], $local + [
                    'date' => $saleDate->toDateString(), 'amount' => $paid, 'payment_name' => 'Cash',
                    'payment_details' => '[]', 'multi_currency_rate' => 1,
                ]);
            }

            $expenseCategory = $save('expense_categories', $scope + ['name' => 'Entertainment (Demo)'], ['del_status' => 'Live']);
            $incomeCategory = $save('income_categories', $scope + ['name' => 'Venue Hire (Demo)'], ['del_status' => 'Live']);
            $save('expenses', $scope + ['category_id' => $expenseCategory, 'outlet_id' => $outlet->id, 'employee_id' => $staff, 'amount' => 18000], $local + [
                'date' => $date, 'payment_method_id' => $cash->id,
            ]);
            $save('incomes', $scope + ['category_id' => $incomeCategory, 'employee_id' => $staff, 'amount' => 30000], $owned + [
                'date' => $date, 'payment_method_id' => $cash->id,
            ]);
            $save('registers', $scope + ['counter_id' => $counter, 'user_id' => $staff], [
                'outlet_id' => $outlet->id, 'opening_balance' => 15000, 'closing_balance' => 55000,
                'sale_paid_amount' => 40000, 'register_status' => 2, 'opening_balance_date_time' => $stamp,
                'date' => $date, 'opening_details' => '[]', 'del_status' => 'Live',
            ]);

            $flashSale = $save('ecommerce_flash_sales', $scope + ['title' => 'Velvet Happy Hour (Demo)'], $owned + [
                'description' => 'Sample mocktail promo', 'discount_type' => 'fixed', 'discount_value' => 400,
                'starts_at' => $day->toDateTimeString(), 'ends_at' => $day->copy()->addDays(14)->toDateTimeString(),
                'status' => 'Active',
            ]);
            $save('ecommerce_flash_sale_items', ['flash_sale_id' => $flashSale, 'item_id' => $items['HIBISCUS']], [
                'flash_price' => 1800, 'sort_id' => 1,
            ]);
            $save('ecommerce_contacts', $scope + ['email' => 'velvet-events@example.test', 'subject' => 'Demo birthday reservation'], [
                'name' => 'Demo Events Guest', 'message' => 'Can we reserve the lounge for 12 people?', 'del_status' => 'Live',
            ]);
            // The demo annex isolates this profile from the existing printer settings.
            $save('print_settings', $scope + ['branch_id' => $annex], [
                'paper_size' => '80mm', 'print_method' => 'browser', 'cash_drawer' => 'OFF',
                'status' => 'active', 'character_encoding' => 'UTF-8', 'copies' => 1,
                'margins' => json_encode(['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0], JSON_THROW_ON_ERROR),
            ]);
        });

        $this->command?->info('Velvet Lounge demo data is ready. Existing fixture rows were preserved.');
    }

    private function ensurePrintSettingColumns(): void
    {
        // Reconstructed installs may lack fields the print settings controller writes.
        $fields = ['default_printer' => 255, 'paper_size' => 30, 'print_method' => 30,
            'cash_drawer' => 3, 'status' => 16, 'character_encoding' => 50];
        $missing = array_diff_key($fields, array_flip(Schema::getColumnListing('print_settings')));
        if ($missing !== []) {
            Schema::table('print_settings', function (Blueprint $table) use ($missing) {
                foreach ($missing as $column => $length) {
                    $table->string($column, $length)->nullable();
                }
            });
        }
    }
}
