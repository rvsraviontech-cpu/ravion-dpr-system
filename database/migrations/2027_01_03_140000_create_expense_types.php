<?php

use App\Models\ExpenseType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly Expenses holds its own bills, each of a type from this list. Expenses entered before under a
 * name that clearly means one of the types move there. The rest stay in Bills to Pay as they are.
 */
return new class extends Migration
{
    private const TYPES = ['Salaries', 'Rent', 'Groceries Bills', 'Phone Bill', 'Internet Bill', 'Electricity Bills', 'Software Bills', 'Miscellaneous Bills'];

    /** Names used before that do not read like the type they mean. */
    private const ALSO = ['electricity and water' => 'Electricity Bills', 'telephone' => 'Phone Bill', 'mobile' => 'Phone Bill', 'misc' => 'Miscellaneous Bills', 'other' => 'Miscellaneous Bills'];

    public function up(): void
    {
        Schema::create('expense_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::table('expense_types')->insert(array_map(fn (string $name): array => ['name' => $name, 'created_at' => now(), 'updated_at' => now()], self::TYPES));

        foreach ($this->others()->whereNotNull('category')->distinct()->pluck('category') as $category) {
            if ($type = self::ALSO[mb_strtolower(trim($category))] ?? ExpenseType::like($category)?->name) {
                $this->others()->where('category', $category)->update(['kind' => 'Monthly expense', 'category' => $type]);
            }
        }
        foreach (DB::table('expense_instructions')->whereNotNull('topic')->distinct()->pluck('topic') as $topic) {
            if ($type = ExpenseType::like($topic)?->name) {
                DB::table('expense_instructions')->where('topic', $topic)->update(['topic' => $type]);
            }
        }
    }

    public function down(): void
    {
        DB::table('account_bills')->where('kind', 'Monthly expense')->update(['kind' => 'Other']);
        Schema::dropIfExists('expense_types');
    }

    /** Bills entered by hand, not the auto and hamali charges of a delivery. */
    private function others(): Builder
    {
        return DB::table('account_bills')->where('kind', 'Other')
            ->whereNotExists(fn (Builder $charge) => $charge->from('material_received_charges')->whereColumn('material_received_charges.account_bill_id', 'account_bills.id'));
    }
};
