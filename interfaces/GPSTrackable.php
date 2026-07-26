<?php
// ---------- PART 3: Interface ----------
// Only vehicle types that carry GPS hardware implement this.
// Bike deliberately does NOT implement it — see Bike.php.

interface GPSTrackable
{
    public function getCurrentLocation(): string;
}
