<?php
// Builds the correct Car / Bike / Truck / Bus object from a raw DB row.

require_once __DIR__ . '/../interfaces/GPSTrackable.php';
require_once __DIR__ . '/../traits/Discountable.php';
require_once __DIR__ . '/../classes/Vehicle.php';
require_once __DIR__ . '/../classes/Car.php';
require_once __DIR__ . '/../classes/Bike.php';
require_once __DIR__ . '/../classes/Truck.php';
require_once __DIR__ . '/../classes/Bus.php';

class VehicleFactory
{
    public static function createFromRow(array $row): Vehicle
    {
        $vehicle = match ($row['vehicle_type']) {
            'Car'   => new Car($row['brand'], $row['model'], $row['reg_number'], (float) $row['base_rate']),
            'Bike'  => new Bike($row['brand'], $row['model'], $row['reg_number'], (float) $row['base_rate']),
            'Truck' => new Truck($row['brand'], $row['model'], $row['reg_number'], (float) $row['base_rate']),
            'Bus'   => new Bus($row['brand'], $row['model'], $row['reg_number'], (float) $row['base_rate']),
            default => throw new InvalidArgumentException("Unknown vehicle_type: {$row['vehicle_type']}"),
        };

        $vehicle->setMeta(
            $row['id'],
            $row['tier'],
            $row['location'],
            $row['image_path']   ?? null,
            $row['description']  ?? null,
            $row['is_available'] ?? 1
        );

        return $vehicle;
    }
}
