<?php

namespace App\Http\Controllers;

use App\Models\CrmNotification;
use App\Models\Forwarding;
use App\Models\User;
use App\Services\CrmNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Month-end packs forwarded to the Managing Director: debtors and creditors,
 * payroll and expenses.
 */
class ForwardingController extends Controller
{
    public const KINDS = ['ledger' => 'Debtors and creditors', 'payroll' => 'Payroll', 'expenses' => 'Expenses'];

    public function store(Request $request, CrmNotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:'.implode(',', array_keys(self::KINDS))],
            'label' => ['required', 'string', 'max:180'],
            'period' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $forwarding = Forwarding::query()->create([
            'forwardable_type' => 'period',
            'forwardable_id' => 0,
            'kind' => $data['kind'],
            'label' => $data['label'],
            'forwarded_by' => $request->user()->id,
            'forwarded_at' => now(),
            'note' => $data['note'] ?? null,
        ]);

        $directors = User::query()
            ->where('role', User::ROLE_MANAGING_DIRECTOR)
            ->where('is_active', true)
            ->get();

        if ($directors->isNotEmpty()) {
            $notifications->notifyUsers(
                $directors,
                'forwarded_document',
                self::KINDS[$data['kind']].' forwarded',
                trim(($data['period'] ?? '').' '.$data['label']).' forwarded by '.$request->user()->name,
                null,
                ['forwarding_id' => $forwarding->id],
            );
        }

        return back()->with('success', self::KINDS[$data['kind']].' forwarded to the Managing Director.');
    }

    public function latest(string $kind, ?string $period = null): ?Forwarding
    {
        return Forwarding::query()
            ->where('kind', $kind)
            ->when($period, fn ($q) => $q->where('label', 'like', $period.'%'))
            ->latest('forwarded_at')
            ->first();
    }
}
