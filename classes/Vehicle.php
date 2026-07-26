<?php
// ---------- PART 1: Abstract base class ----------

abstract class Vehicle
{
    protected $brand;
    protected $model;
    protected $regNumber;
    protected $baseRate;

    // Extra fields for the "Vehicle For You" web app
    protected $id;
    protected $tier;
    protected $location;
    protected $imagePath;
    protected $description;
    protected $isAvailable;

    public function __construct($brand, $model, $regNumber, $baseRate)
    {
        $this->brand     = $brand;
        $this->model     = $model;
        $this->regNumber = $regNumber;
        $this->baseRate  = $baseRate;
    }

    // Concrete method shared by every vehicle
    public function getDetails(): string
    {
        return "Brand: {$this->brand} | Model: {$this->model} | Reg: {$this->regNumber} | Type: {$this->getType()}";
    }

    public function calculateRent(int $days, int $hours = 0, int $minutes = 0): float
    {
        $totalDays = $days + ($hours / 24.0) + ($minutes / 1440.0);
        return $this->rentPerDay() * $totalDays;
    }

    // Each vehicle type prices its daily rent differently
    abstract public function rentPerDay(): float;

    // Each vehicle returns its own label ("Car", "Bike", "Truck", "Bus")
    abstract public function getType(): string;

    // ---- Simple getters used by the front-end (index.php / ajax) ----
    public function getId()          { return $this->id; }
    public function getBrand()       { return $this->brand; }
    public function getModel()       { return $this->model; }
    public function getRegNumber()   { return $this->regNumber; }
    public function getBaseRate()    { return $this->baseRate; }
    public function getTier()        { return $this->tier; }
    public function getLocation()    { return $this->location; }
    public function getImagePath()   { return $this->imagePath; }
    public function getDescription() { return $this->description; }
    public function isAvailable()    { return (bool) $this->isAvailable; }

    public function setMeta($id, $tier, $location, $imagePath = null, $description = null, $isAvailable = 1): void
    {
        $this->id          = $id;
        $this->tier        = $tier;
        $this->location    = $location;
        $this->imagePath   = $imagePath;
        $this->description = $description;
        $this->isAvailable = $isAvailable;
    }
}
