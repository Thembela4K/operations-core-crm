<nav aria-label="Dashboard quick actions" class="{{ $finance ? 'flex flex-wrap gap-2' : 'dashboard-quick-links' }}">
    @if($user->canAccessModule('approvals'))
        <a class="{{ $finance ? 'btn-primary' : 'link' }}" href="{{ route('approvals.index') }}">Approvals</a>
    @elseif($finance && $user->canCreateInvoices())
        <a class="{{ $finance ? 'btn-primary' : 'link' }}" href="{{ route('invoices.create') }}">New invoice</a>
    @endif
    <a class="{{ $finance ? 'btn-secondary' : 'link' }}" href="{{ route('tasks.index') }}">Week Plan</a>
    @if($user->canTriageItTickets())
        <a class="{{ $finance ? 'btn-secondary' : 'link' }}" href="{{ route('tickets.index', ['scope' => 'open']) }}">IT queue</a>
    @elseif(! $finance)
        <a class="{{ $finance ? 'btn-secondary' : 'link' }}" href="{{ route('tickets.index', ['scope' => 'mine']) }}">My IT tickets</a>
    @endif
    @if($sppraUrl)
        <a class="{{ $finance ? 'btn-secondary' : 'link' }}" href="{{ $sppraUrl }}" target="_blank" rel="noopener noreferrer">SPPRA Tender Site</a>
    @endif
</nav>
