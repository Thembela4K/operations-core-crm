<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinanceVisibleActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_director_sees_expense_statement_buttons(): void
    {
        $director = $this->account(User::ROLE_DIRECTOR);
        $frontDesk = $this->account(User::ROLE_RECEPTION);
        $this->actingAs($director)->post(route('expenses.store'), [
            'category' => 'Rent',
            'payee' => 'Test Landlord',
            'expense_date' => today()->toDateString(),
            'amount' => 5000,
            'vat_amount' => 0,
            'status' => 'Recorded',
        ])->assertRedirect();

        $statement = route('ledger.expenses-statement');
        $expense = Expense::query()->firstOrFail();
        $this->get(route('expenses.index'))->assertOk()->assertSee($statement, false);
        $this->get(route('expenses.edit', $expense))->assertOk()->assertDontSee('Upload Receipt');
        $this->actingAs($frontDesk)->get(route('expenses.index'))->assertOk()->assertDontSee($statement, false);
        $this->get(route('expenses.edit', $expense))->assertOk()->assertSee('Upload Receipt');
        $this->get($statement)->assertForbidden();
    }

    public function test_claim_receipts_work_for_owner_and_decider_but_not_other_staff(): void
    {
        Storage::fake('local');
        $owner = $this->account(User::ROLE_DEPARTMENT_USER);
        $other = $this->account(User::ROLE_DEPARTMENT_USER);
        $office = $this->account(User::ROLE_OFFICE_ADMIN);
        $hr = $this->account(User::ROLE_HR);
        $claim = Claim::query()->create([
            'claim_number' => 'CLM-TEST-01', 'user_id' => $owner->id, 'title' => 'Fuel to site',
            'category' => 'Fuel', 'amount' => 450, 'status' => Claim::STATUS_SUBMITTED, 'submitted_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('documents.store'), [
            'module' => 'claim',
            'record_id' => $claim->id,
            'document' => UploadedFile::fake()->create('fuel-slip.pdf', 1, 'application/pdf'),
        ])->assertRedirect();
        $receipt = $claim->documents()->firstOrFail();
        $download = route('documents.download', $receipt);
        foreach ([$owner, $office] as $user) {
            $this->actingAs($user)->get(route('claims.show', $claim))->assertOk()->assertSee($download, false);
            $this->get($download)->assertDownload('fuel-slip.pdf');
        }
        $this->actingAs($hr)->get(route('claims.show', $claim))->assertOk()->assertDontSee($download, false)->assertDontSee('Attach Receipt');
        $this->get($download)->assertForbidden();
        $this->actingAs($other)->get(route('claims.show', $claim))->assertForbidden();
        $this->get($download)->assertForbidden();
        Storage::delete($receipt->path);
        $this->actingAs($owner)->get(route('claims.show', $claim))->assertOk()->assertDontSee($download, false);
    }

    public function test_read_only_management_sees_expense_details_but_no_write_actions(): void
    {
        $director = $this->account(User::ROLE_DIRECTOR);
        $md = $this->account(User::ROLE_MANAGING_DIRECTOR);
        $this->actingAs($director)->post(route('expenses.store'), [
            'category' => 'Rent', 'payee' => 'Test Landlord',
            'expense_date' => today()->toDateString(), 'amount' => 5000, 'vat_amount' => 0, 'status' => 'Pending',
        ])->assertRedirect();

        $this->actingAs($md)->get(route('expenses.index'))->assertOk()
            ->assertDontSee(route('expenses.create'), false)->assertDontSee(route('forwardings.store'), false);
        $this->get(route('expenses.edit', Expense::query()->firstOrFail()))->assertOk()->assertDontSee('Save Expense');
        $this->get(route('claims.index'))->assertOk()->assertDontSee(route('claims.create'), false);
        $this->get(route('expenses.create'))->assertForbidden();
        $this->get(route('claims.create'))->assertForbidden();
    }

    private function account(string $role): User
    {
        return User::query()->create([
            'name' => $role, 'email' => fake()->unique()->safeEmail(), 'password' => 'password',
            'role' => $role, 'is_active' => true,
        ]);
    }
}
