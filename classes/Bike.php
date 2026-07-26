<?php
// ---------- PART 2: Bike ----------
// Note: Bike does NOT implement GPSTrackable — this is intentional.

class Bike extends Vehicle
{
    use Discountable;

    public function __construct($brand, $model, $regNumber, $baseRate)
    {
        parent::__construct($brand, $model, $regNumber, $baseRate);
    }

    public function rentPerDay(): float
    {
        return $this->baseRate; // no extra charge
    }

    public function getType(): string
    {
        return "Bike";
    }
}
