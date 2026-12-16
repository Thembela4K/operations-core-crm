<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The audit trail, read-only. Management may see every recorded action with the
 * person, the record, the time and the address it came from.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canViewAuditLogs(), 403, 'Audit logs are visible to Management only.');

        $logs = AuditLog::query()
            ->with(['user:id,name,role', 'auditable'])
            ->when($request->filled('user_id'), fn ($query) => $query->where('user_id', $request->integer('user_id')))
            ->when($request->filled('event'), fn ($query) => $query->where('event', $request->string('event')->toString()))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search): void {
                    $inner->where('description', 'like', "%{$search}%")
                        ->orWhere('event', 'like', "%{$search}%")
                        ->orWhere('auditable_type', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('browser_id'), fn ($query) => $query->where('browser_id', strtolower($request->string('browser_id')->trim()->toString())))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('to')))
            ->latest('id')
            ->paginate(40)
            ->withQueryString();

        return view('audit.index', [
            'logs' => $logs,
            'events' => AuditLog::query()->select('event')->distinct()->orderBy('event')->pluck('event'),
            'people' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
