<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\FinanceRecordPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PayrollRecordPdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_and_finalising_payroll_attaches_versioned_schedule_pdfs(): void
    {
        Storage::fake('local');
        $director = $this->director();
        $this->actingAs($director);

        $payload = [
            'period_month' => '2026-12',
            'employees' => [$director->id => ['gross' => 10000]],
        ];
        $this->post(route('payroll.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $run = PayrollRun::query()->firstOrFail();
        $pdfs = app(FinanceRecordPdfService::class);
        $draft = $pdfs->versions($run)->sole();

        $this->assertSame(Document::CATEGORY_FINANCE_RECORD, $draft->category);
        $this->assertSame('application/pdf', $draft->mime_type);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($draft->path));
        $this->assertSame('PR-2026-12.pdf', $draft->original_name);

        $payload['employees'][$director->id]['gross'] = 12000;
        $this->put(route('payroll.update', $run), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $revised = $pdfs->versions($run)->latest('id')->firstOrFail();
        $this->assertNotSame($draft->id, $revised->id);

        $this->post(route('payroll.finalise', $run))->assertRedirect()->assertSessionHasNoErrors();
        $final = $pdfs->versions($run)->latest('id')->firstOrFail();
        $this->assertSame(PayrollRun::STATUS_AWAITING_APPROVAL, $run->fresh()->status);
        $this->assertNotSame($revised->id, $final->id);
        $this->assertSame($final->id, $pdfs->get($run)->id);
        Storage::disk('local')->assertExists([$draft->path, $revised->path, $final->path]);

        $this->get(route('payroll.index'))->assertOk()
            ->assertSee(route('finance-records.forward', ['kind' => 'payroll', 'record' => $run->id]))
            ->assertSee(route('finance-records.pdf', ['kind' => 'payroll', 'record' => $run->id]));
    }

    private function director(): User
    {
        return User::query()->create([
            'name' => 'Payroll test director',
            'email' => 'payroll-pdf@example.test',
            'password' => 'test-password',
            'role' => User::ROLE_DIRECTOR,
            'is_active' => true,
        ]);
    }
}
