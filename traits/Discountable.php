<?php
// ---------- PART 4: Trait ----------
// Reusable loyalty-discount logic shared by every vehicle type.

trait Discountable
{
    public function applyDiscount(float $amount, float $percent): float
    {
        $discountValue = $amount * ($percent / 100);
        return $amount - $discountValue;
    }
}
