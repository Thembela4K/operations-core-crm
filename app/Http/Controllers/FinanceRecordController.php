<?php

namespace App\Http\Controllers;

use App\Models\Forwarding;
use App\Models\User;
use App\Services\CrmNotificationService;
use App\Services\FinanceRecordPdfService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceRecordController extends Controller
{
    public function pdf(Request $request, string $kind, int $record, FinanceRecordPdfService $pdfs): StreamedResponse
    {
        $class = $this->authorizeKind($request->user(), $kind);
        $data = $request->validate(['version' => ['nullable', 'integer', 'min:1']]);
        if (isset($data['version'])) {
            // Keep the forwarded snapshot accessible even if its draft source was later removed.
            $pointer = new $class;
            $pointer->setAttribute($pointer->getKeyName(), $record);
            $document = $pdfs->versions($pointer)->findOrFail($data['version']);
        } else {
            $document = $pdfs->get($class::query()->findOrFail($record));
        }

        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->path), 404);

        return $disk->download($document->path, $document->original_name, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function forward(Request $request, string $kind, int $record, FinanceRecordPdfService $pdfs, CrmNotificationService $notifications): RedirectResponse
    {
        $actor = $request->user();
        abort_if($actor->isReadOnly(), 403);
        abort_unless($kind === 'payroll' && $actor->canManagePayroll(), 403);
        $class = $this->authorizeKind($actor, $kind);
        $model = $class::query()->findOrFail($record);

        $directors = User::query()->where('role', User::ROLE_MANAGING_DIRECTOR)->where('is_active', true)->get();
        if ($directors->isEmpty()) {
            return back()->with('warning', 'No active Managing Director account was found. Nothing was forwarded.');
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        // Forwarding a draft payroll is the submission: it must be waiting for
        // approval by the time the Managing Director opens it.
        if ($model instanceof \App\Models\PayrollRun && $model->isDraft()) {
            $model->update([
                'status' => \App\Models\PayrollRun::STATUS_AWAITING_APPROVAL,
                'approval_requested_at' => now(),
            ]);
            $model->refresh();
        }

        $document = $pdfs->get($model);
        $label = $pdfs->typeLabel($model).' '.$pdfs->reference($model);

        DB::transaction(function () use ($actor, $model, $kind, $record, $document, $directors, $notifications, $data, $label): void {
            $forwarding = Forwarding::query()->create([
                'forwardable_type' => $model->getMorphClass(),
                'forwardable_id' => $model->getKey(),
                'kind' => $kind === 'payroll' ? 'payroll' : 'ledger',
                'label' => $label,
                'forwarded_by' => $actor->id,
                'forwarded_at' => now(),
                'note' => $data['note'] ?? null,
            ]);

            $notifications->notifyUsers($directors, 'forwarded_document', $label.' forwarded',
                'Forwarded by '.$actor->name.($forwarding->note ? ': '.$forwarding->note : '.'),
                $kind === 'payroll'
                    ? route('payroll.show', $record)
                    : route('finance-records.pdf', ['kind' => $kind, 'record' => $record, 'version' => $document->id], false),
                ['forwarding_id' => $forwarding->id, 'document_id' => $document->id, 'record_kind' => $kind, 'record_id' => $record]);
        });

        return back()->with('success', $label.' forwarded to the Managing Director.');
    }

    /** @return class-string<Model> */
    private function authorizeKind(User $user, string $kind): string
    {
        $class = FinanceRecordPdfService::MODELS[$kind] ?? null;
        abort_unless($class, 404);
        abort_unless($kind === 'payroll' ? $user->canManagePayroll() : $user->canAccessModule('finance'), 403);

        return $class;
    }
}
