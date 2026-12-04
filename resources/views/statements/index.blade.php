@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Client Statements</h1>
            <p class="page-subtitle">What each client owes, and a reminder you can send from here.</p>
        </div>
    </div>

    <section class="panel mt-6 overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Client</th>
                    <th class="text-right">Open invoices</th>
                    <th>Oldest due</th>
                    <th class="text-right">Balance</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($clients as $client)
                    <tr>
                        <td>
                            <strong>{{ $client->name }}</strong>
                            <span class="block text-xs text-neutral-500">{{ $client->billing_email ?: ($client->email ?: 'no email on file') }}</span>
                        </td>
                        <td class="text-right">{{ $client->unpaid_count }}</td>
                        <td>{{ $client->oldest_due ? \Illuminate\Support\Carbon::parse($client->oldest_due)->format('d M Y') : '—' }}</td>
                        <td class="text-right"><strong>E{{ number_format((float) $client->unpaid_total, 2) }}</strong></td>
                        <td class="text-right">
                            <div class="flex flex-wrap justify-end gap-2">
                                <a class="link" href="{{ route('statements.show', $client) }}">Statement</a>
                                <form method="POST" action="{{ route('statements.remind', $client) }}">
                                    @csrf
                                    <button class="link" type="submit">Send reminder</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><p class="empty">No outstanding client balances.</p></td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $clients->links() }}</div>
    </section>

    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Recent reminders</h2>
            <span>Logged sends</span>
        </div>
        <table class="data-table mt-4">
            <thead><tr><th>Recipient</th><th>Subject</th><th>Status</th><th>When</th></tr></thead>
            <tbody>
                @forelse($reminders as $log)
                    <tr>
                        <td>{{ $log->recipient }}</td>
                        <td>{{ $log->subject }}</td>
                        <td>{{ $log->status }}</td>
                        <td>{{ $log->created_at?->format('d M Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4"><p class="empty">No reminders sent yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
@endsection
