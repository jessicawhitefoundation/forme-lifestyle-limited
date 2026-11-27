<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    protected $fillable = ['cart_id', 'product_variant_id', 'quantity', 'selected_size'];

    public function getSizeAttribute(): ?string
    {
        return $this->selected_size ?? $this->variant->size;
    }

    public function getVariantDescriptionAttribute(): string
    {
        return collect([$this->variant->color, $this->size])->filter()->implode(' / ');
    }

    public function needsSizeSelection(): bool
    {
        $sizes = $this->variant->selectableSizes();

        return $sizes !== [] && ! in_array($this->selected_size, $sizes, true);
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function getLineTotalAttribute(): float
    {
        return $this->variant->final_price * $this->quantity;
    }
}
