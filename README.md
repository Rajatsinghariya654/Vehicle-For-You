# Vehicle For You

Vehicle For You is a PHP and MySQL vehicle rental app with a public booking flow, user accounts, and an admin panel for managing vehicles, users, and rentals. The app uses an OOP model layer with an abstract vehicle base class, inheritance, an interface, a trait, and a factory that turns database rows into the right vehicle object.

## Features

User side:
- Browse vehicles from the home page
- Filter by vehicle type, tier, and keyword
- Register, log in, and manage a profile
- Book a vehicle for a chosen number of days
- View rental history and booking details
- See a one-time return reminder popup after login if any rental is overdue

Admin side:
- Log in through a separate admin area
- Add, edit, delete, and toggle vehicles
- View rental records and registered users
- Upload vehicle images

## Project Structure

```
vehicle-for-you/
├── index.php
├── login.php
├── register.php
├── profile.php
├── admin/
├── ajax/
├── assets/
├── classes/
├── config/
├── database/
├── includes/
├── interfaces/
└── traits/
```

Key files:
- [database/schema.sql](database/schema.sql) defines the MySQL schema and sample fleet data
- [config/database.php](config/database.php) contains the PDO connection settings
- [includes/VehicleFactory.php](includes/VehicleFactory.php) maps database rows to vehicle objects
- [classes/Vehicle.php](classes/Vehicle.php) contains the shared vehicle behavior
- [classes/User.php](classes/User.php) contains user lookup and password helpers

## Database Schema

The schema creates four tables:

| Table | Purpose |
| --- | --- |
| `admins` | Admin login credentials stored with bcrypt hashes |
| `users` | Registered users with name, email, phone, city, profile picture, and password hash |
| `vehicles` | Fleet records with brand, model, reg number, base rate, type, tier, location, description, image, and availability |
| `rentals` | Booking records linking a user and a vehicle, with day count, pricing, discount, pickup date, and status |

The sample data in [database/schema.sql](database/schema.sql) includes a default admin account and a starter fleet.

## Setup

1. Copy the project folder into `C:\xampp\htdocs\`.
2. Start Apache and MySQL in XAMPP.
3. Import [database/schema.sql](database/schema.sql) into MySQL using phpMyAdmin or the MySQL client.
4. Update database credentials in [config/database.php](config/database.php) if your local setup uses a non-default username or password.
5. Open the app at `http://localhost/vehicle-for-you/`.
6. Open the admin panel at `http://localhost/vehicle-for-you/admin/login.php`.

## Return Reminder Popup

When a user logs in, the app checks confirmed rentals using the existing `rentals` table data. If a rental is overdue, a one-time browser alert is shown immediately after login with:

- the vehicle name
- the number of overdue days
- an estimated extra charge based on the daily rate

The reminder is session-based and uses `booked_at`, `pickup_date`, `days`, and `rent_per_day` from the current booking records. No schema change is required for this behavior.

## Default Credentials

| Role | Username | Password |
| --- | --- | --- |
| Admin | `admin` | admin123|

Create user accounts through the registration page.

If you need to reset the admin account, generate a new bcrypt hash with PHP and update the `admins.password_hash` value in the database.

## How Booking Works

1. A user selects a vehicle from the public listing.
2. The booking request goes through the AJAX booking endpoint.
3. `VehicleFactory` builds the matching `Car`, `Bike`, `Truck`, or `Bus` object.
4. The vehicle class calculates the rent, and the booking flow applies the discount.
5. Confirmed bookings are stored in `rentals` and shown in the user profile.
6. On the next login, overdue rentals trigger a return reminder popup and an estimated extra-charge notice.

## OOP Model

- `Vehicle` is the abstract base class.
- `Car`, `Bike`, `Truck`, and `Bus` implement the concrete pricing and type behavior.
- `GPSTrackable` is used for vehicle types that expose a location method.
- `Discountable` provides shared discount logic.
- `VehicleFactory` converts database rows into domain objects.

## Notes

- Uploaded vehicle images are stored under `assets/uploads/vehicles/`.
- The admin password should be set explicitly in the database before first login.
- The overdue reminder popup is shown only once per login session.
- The current late-fee estimate is based on overdue days multiplied by the daily rate.

## Screenshots

> Images load from `assets/images/screenshot/` (relative to this README, so they render automatically on GitHub — no code changes needed).

![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141347.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141406.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141434.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141531.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141544.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141604.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20142156.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141707.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141721.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141740.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141803.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141818.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20141832.png)
![Screenshot](assets/images/screenshot/Screenshot%202026-07-26%20142009.png)