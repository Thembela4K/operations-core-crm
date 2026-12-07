<dialog class="invoice-editor__dialog" data-invoice-customer-dialog aria-labelledby="editor-add-customer-title">
    <form method="POST" action="{{ route('invoices.customers.store') }}" data-invoice-customer-form>
        @csrf
        <h2 id="editor-add-customer-title">Add customer</h2>
        <p class="invoice-editor__muted">Save this customer to the CRM and select them on your {{ $draftDocument }}.</p>
        <div class="invoice-editor__field-error" data-invoice-customer-error role="alert" hidden></div>
        <label>
            <span class="label">Customer or company name</span>
            <input class="input" name="name" maxlength="255" required autofocus>
        </label>
        <label>
            <span class="label">Billing email</span>
            <input class="input" name="billing_email" type="email" maxlength="255">
        </label>
        <label>
            <span class="label">Phone</span>
            <input class="input" name="phone" type="tel" maxlength="50">
        </label>
        <label>
            <span class="label">Billing address</span>
            <textarea class="input" name="address" maxlength="2000" rows="3"></textarea>
        </label>
        <div class="invoice-editor__dialog-actions">
            <button class="btn-secondary" type="button" data-invoice-customer-cancel>Cancel</button>
            <button class="invoice-editor__primary" type="submit">Save customer</button>
        </div>
    </form>
</dialog>
