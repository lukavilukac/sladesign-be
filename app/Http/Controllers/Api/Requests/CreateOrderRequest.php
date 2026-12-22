<?php

namespace App\Http\Controllers\Api\Requests;

use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Services\OrderAudit;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateOrderRequest extends FormRequest
{
    // Far above a normal order. The shop itself stops at 8 in the cart, but adding the product again can exceed that.
    private const MAX_QUANTITY = 50;

    private const MAX_LINES = 100;

    protected function failedValidation(Validator $validator)
    {
        $audit = app(OrderAudit::class);
        if ($audit->attempt) {
            $audit->attempt->update(['status' => 'validation_failed']);
            $audit->record('validation_failed', properties: ['errors' => $validator->errors()->toArray()]);
        }
        parent::failedValidation($validator);
    }

    public function rules(): array
    {
        return [
            'subject' => 'prohibited', // Hidden in the shop's form, so only a bot fills it in
            'checkout_id' => 'nullable|uuid',
            'email_address' => 'required|email|min:5|max:50',
            'first_name' => 'required|string|min:2|max:255',
            'last_name' => 'required|string|min:2|max:255',
            'delivery_method' => ['nullable', Rule::in([Order::DELIVERY, Order::PICKUP])],
            'city' => 'required_unless:delivery_method,pickup|nullable|string|min:2|max:255',
            'postal_code' => 'nullable|string|max:255',
            'country_name' => 'required|string',
            'country_code' => 'required|string',
            'phone_number' => 'required',
            'address' => 'required_unless:delivery_method,pickup|nullable|string|min:2|max:255',
            'apartment' => 'present_unless:delivery_method,pickup|nullable|string|max:255',
            'note' => 'nullable|string|max:1000',
            'price' => 'required|numeric',
            'order_lines' => 'required|array|max:'.self::MAX_LINES,
            'order_lines.*.price' => 'required|numeric',
            'order_lines.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->withoutTrashed()],
            'order_lines.*.quantity' => 'required|integer|min:1|max:'.self::MAX_QUANTITY,
            'order_lines.*.modifier_ids' => ['nullable', 'array', 'exists:modifiers,id'],
        ];
    }

    /**
     * Prices come from the catalog, so each line must carry exactly one modifier from every group of its product.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->input('order_lines') as $index => $line) {
                $selected = collect($line['modifier_ids'] ?? []);
                $groups = Product::with('modifier_groups.modifiers')->find($line['product_id'])->modifier_groups
                    ->filter(fn ($group) => $group->modifiers->isNotEmpty());
                $valid = $selected->count() === $groups->count()
                    && $groups->every(fn ($group) => $group->modifiers->whereIn('id', $selected)->count() === 1);

                if (! $valid) {
                    $validator->errors()->add("order_lines.$index.modifier_ids", 'The selected modifiers are invalid for this product.');
                }
            }
        }];
    }
}
