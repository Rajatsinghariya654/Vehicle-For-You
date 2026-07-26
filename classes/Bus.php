<?php
// ---------- STRETCH GOAL: Bus (4th vehicle type) ----------

class Bus extends Vehicle implements GPSTrackable
{
    use Discountable;

    public function __construct($brand, $model, $regNumber, $baseRate)
    {
        parent::__construct($brand, $model, $regNumber, $baseRate);
    }

    public function rentPerDay(): float
    {
        return $this->baseRate + 1500; // permit + heavy-vehicle surcharge
    }

    public function getType(): string
    {
        return "Bus";
    }

    public function getCurrentLocation(): string
    {
        $place = $this->location ?? "Jaipur, Rajasthan";
        return "{$this->brand} {$this->model} is at {$place}";
    }
}
