<?php

use App\Exports\LegacyBudgetExport;
use App\Models\BudgetItem;
use App\Models\BudgetPlan;
use App\Models\Enums\BudgetType;
use App\Models\FiscalYear;
use App\Models\Legacy\LegacyBudgetPlan;
use App\States\BudgetPlan\Active;
use Cknow\Money\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as ExcelFacade;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * The legacy budget export (download/hhp/{id}/{type}) reads the same budget_item rows through the
 * legacy views. Names written in the new editor must arrive as text, while the export's own
 * =SUM cells stay formulas (OP#665).
 */
uses(DatabaseTransactions::class);

it('exports group and title names starting with "=" as text and keeps its sum formulas', function (): void {
    $year = FiscalYear::create(['start_date' => '2095-01-01', 'end_date' => '2095-12-31']);
    $plan = BudgetPlan::create(['fiscal_year_id' => $year->id, 'state' => Active::class]);
    $group = BudgetItem::create([
        'budget_plan_id' => $plan->id, 'is_group' => true, 'budget_type' => BudgetType::EXPENSE,
        'position' => 0, 'short_name' => 'A', 'name' => '=3+3', 'value' => Money::EUR(0),
    ]);
    BudgetItem::create([
        'budget_plan_id' => $plan->id, 'parent_id' => $group->id, 'is_group' => false, 'budget_type' => BudgetType::EXPENSE,
        'position' => 0, 'short_name' => '=2+2', 'name' => '=1+1', 'value' => Money::EUR(100, true),
    ]);

    $path = tempnam(sys_get_temp_dir(), 'hhp').'.xlsx';
    file_put_contents($path, ExcelFacade::raw(new LegacyBudgetExport(LegacyBudgetPlan::findOrFail($plan->id)), Excel::XLSX));
    try {
        $sheet = IOFactory::load($path)->getActiveSheet();
    } finally {
        File::delete($path);
    }

    $types = [];
    foreach ($sheet->toArray(null, false, false, true) as $row => $columns) {
        foreach ($columns as $column => $value) {
            if ($value !== null) {
                $types[trim((string) $value)][] = $sheet->getCell($column.$row)->getDataType();
            }
        }
    }

    expect($types['=1+1'])->toBe([DataType::TYPE_STRING])
        ->and($types['=2+2'])->toBe([DataType::TYPE_STRING])
        ->and($types['=3+3'])->toBe([DataType::TYPE_STRING]);
    // the group row's and the section's =SUM(...) cells are still live formulas
    $sumTypes = collect($types)->filter(fn (array $t, string $text): bool => str_starts_with($text, '=SUM('))->flatten()->unique()->values()->all();
    expect($sumTypes)->toBe([DataType::TYPE_FORMULA]);
});
