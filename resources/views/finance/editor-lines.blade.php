@php
    $lineItems = old('items', $editorItems ?? []) ?: [['description' => '', 'quantity' => 1, 'unit_price' => 0, 'discount_amount' => 0, 'taxable' => true]];
@endphp

<section class="invoice-editor__items" aria-labelledby="invoice-products" data-line-items data-invoice-lines data-vat-rate="{{ $vatRate }}">
    <h2 id="invoice-products">Products and services</h2>
    <div class="invoice-editor__table" tabindex="0" role="region" aria-label="{{ $editorLineLabel ?? 'Invoice line items' }}">
        <table>
            <thead><tr>
                <th scope="col"><span class="sr-only">Reorder</span></th>
                <th scope="col">Product/service</th>
                <th scope="col">Description</th>
                <th scope="col">Qty</th>
                <th scope="col">Rate</th>
                <th scope="col">Discount</th>
                <th scope="col">VAT</th>
                <th scope="col" class="text-right">Amount</th>
                <th scope="col"><span class="sr-only">Remove</span></th>
            </tr></thead>
            <tbody data-line-items-body>
                @foreach($lineItems as $index => $item)
                    <tr data-line-item-row>
                        <td>
                            <button class="invoice-editor__row-button" type="button" data-line-drag-handle draggable="true" tabindex="-1" title="Drag to reorder" aria-label="Drag to reorder">⋮⋮</button>
                        </td>
                        <td>
                            <select class="input" aria-label="Product or service" name="items[{{ $index }}][catalog_item_id]" data-catalog-select>
                                <option value="">Custom item</option>
                                @foreach($catalogItems as $catalogItem)
                                    <option value="{{ $catalogItem->id }}"
                                        data-description="{{ $catalogItem->description ?: $catalogItem->name }}"
                                        data-price="{{ $catalogItem->unit_price }}"
                                        data-taxable="{{ $catalogItem->taxable ? 1 : 0 }}"
                                        @selected((int) ($item['catalog_item_id'] ?? 0) === $catalogItem->id)>{{ $catalogItem->name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><textarea class="input" rows="2" aria-label="Description" name="items[{{ $index }}][description]" data-line-description required>{{ $item['description'] ?? '' }}</textarea></td>
                        <td><input class="input" aria-label="Quantity" type="number" step="0.01" min="0.01" name="items[{{ $index }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" data-line-quantity required></td>
                        <td><input class="input" aria-label="Unit rate" type="number" step="0.01" min="0" name="items[{{ $index }}][unit_price]" value="{{ $item['unit_price'] ?? 0 }}" data-line-unit-price required></td>
                        <td><input class="input" aria-label="Discount amount" type="number" step="0.01" min="0" name="items[{{ $index }}][discount_amount]" value="{{ $item['discount_amount'] ?? 0 }}" data-line-discount></td>
                        <td>
                            <input type="hidden" name="items[{{ $index }}][taxable]" value="0">
                            <input class="invoice-editor__check" aria-label="Charge VAT" type="checkbox" name="items[{{ $index }}][taxable]" value="1" data-line-taxable @checked((bool) ($item['taxable'] ?? true))>
                        </td>
                        <td class="text-right"><strong data-line-total>0.00</strong><small hidden data-line-vat></small></td>
                        <td><button class="invoice-editor__row-button" type="button" aria-label="Remove line" title="Remove line" data-line-remove>×</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <button class="btn-secondary invoice-editor__add" type="button" data-line-add>+ Add product or service</button>

    <div class="invoice-editor__summary">
        <div class="invoice-editor__messages">
            @if(isset($editorMessages))
                @include($editorMessages)
            @else
            <label>
                <span class="label">Customer Message</span>
                <textarea class="input" rows="2" name="customer_message" placeholder="Message shown on the invoice">{{ old('customer_message') }}</textarea>
            </label>
            <label>
                <span class="label">Internal memo</span>
                <textarea class="input" rows="2" name="notes" placeholder="Visible to staff only">{{ old('notes') }}</textarea>
            </label>
            @endif
        </div>
        <dl class="invoice-editor__totals">
            <div><dt>Subtotal</dt><dd data-lines-subtotal>0.00</dd></div>
            <div><dt>VAT ({{ $vatRate }}%)</dt><dd data-lines-vat>0.00</dd></div>
            <div class="invoice-editor__total"><dt>Total</dt><dd data-lines-total>0.00</dd></div>
        </dl>
    </div>
</section>
