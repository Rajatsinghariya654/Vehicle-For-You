<?php
// ---------- PART 2: Truck ----------

class Truck extends Vehicle implements GPSTrackable
{
    use Discountable;

    public function __construct($brand, $model, $regNumber, $baseRate)
    {
        parent::__construct($brand, $model, $regNumber, $baseRate);
    }

    public function rentPerDay(): float
    {
        return $this->baseRate + 1000; // heavy-vehicle surcharge
    }

    public function getType(): string
    {
        return "Truck";
    }

    public function getCurrentLocation(): string
    {
        $place = $this->location ?? "Jaipur, Rajasthan";
        return "{$this->brand} {$this->model} is at {$place}";
    }
}
