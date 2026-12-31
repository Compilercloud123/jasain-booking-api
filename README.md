# jasain-booking-api

JASAIN Booking Management API - Laravel on AWS Lambda

## Overview

REST API untuk manajemen booking layanan di platform JASAIN.

- **Runtime**: PHP 8.3 (Bref)
- **Framework**: Laravel 11
- **Entry Point**: `public/index.php`

## Project Structure

```
jasain-booking-api/
├── public/
│   └── index.php          # Lambda entry point
├── app/
│   ├── Http/Controllers/
│   │   └── BookingController.php
│   ├── Models/
│   │   ├── Booking.php
│   │   ├── Service.php
│   │   ├── Tenant.php
│   │   └── User.php
│   └── Services/
│       └── SQSService.php
├── config/
├── database/
│   └── migrations/
├── routes/
│   └── api.php
├── bootstrap/
├── artisan
├── composer.json
├── .gitignore
├── LICENSE
└── README.md
```

## API Endpoints

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| POST | /booking | Create new booking | Yes |
| GET | /booking/{id} | Get booking by ID | Yes |
| GET | /bookings | List bookings | Yes |
| GET | /bookings/user/{userId} | Get user bookings | Yes |
| PUT | /booking/{id} | Update booking | Yes |
| DELETE | /booking/{id} | Delete booking | Yes |
| POST | /booking/{id}/cancel | Cancel booking | Yes |
| GET | /health | Health check | No |

## Deployment

### Install Dependencies

```bash
composer install --no-dev --optimize-autoloader
```

### Generate App Key

```bash
php artisan key:generate
```

### Package for Lambda

```bash
zip -r jasain-booking-api.zip . -x "vendor/*" -x ".*" -x "tests/*" -x "storage/*"
```

### Deploy via AWS CLI

```bash
aws lambda update-function-code     --function-name jasain-booking     --zip-file fileb://jasain-booking-api.zip     --region ap-southeast-3
```

## Environment Variables

Copy `.env.example` to `.env` and fill in values:

| Variable | Description |
|----------|-------------|
| `APP_KEY` | Laravel encryption key |
| `DB_HOST` | RDS Aurora endpoint |
| `DB_DATABASE` | Database name |
| `DB_USERNAME` | Database user |
| `DB_PASSWORD` | Database password |
| `SQS_QUEUE_URL` | SQS queue URL |
| `AWS_REGION` | AWS region (ap-southeast-3) |

⚠️ Never commit `.env` to version control.

## License

MIT
