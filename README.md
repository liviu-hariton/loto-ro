# LotoRo - Romanian Lottery Results for Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/liviu-hariton/loto-ro.svg?style=flat-square)](https://packagist.org/packages/liviu-hariton/loto-ro)
[![Laravel](https://img.shields.io/badge/Laravel-11%20|%2012%20|%2013-f4645f.svg?style=flat-square)](https://github.com/laravel)
[![Total Downloads](https://img.shields.io/packagist/dt/liviu-hariton/loto-ro.svg?style=flat-square)](https://packagist.org/packages/liviu-hariton/loto-ro)
[![License](https://img.shields.io/badge/license-MIT-blue?style=flat-square)](LICENSE.md)

LotoRo is a Laravel package that fetches the results of the Romanian 6/49 and 5/40 lottery games from the official website, starting with January 1998, and stores them in your database. You can then use them through Artisan commands, JSON endpoints or Eloquent models.

### Key Features
* Fetches the draw dates, the numbers, the winners, the prizes and the total prize fund of each **6/49** and **5/40** draw
* Keeps the **special draws** separate from the regular ones that take place on the same date
* Provides **JSON endpoints** for the draws and for statistics: most, least and not drawn numbers, winners, paid prizes
* Exports the data as **JSON** or **CSV**
* Converts the amounts from before July 2005 to the current Romanian LEU ([1 new LEU = 10,000 old LEI](https://ro.wikipedia.org/wiki/Denominare))

## Table of Contents

* [Requirements](#requirements)
* [Installation](#installation)
* [Configuration](#configuration)
  * [Routes](#routes)
  * [Access to the routes](#access-to-the-routes)
* [Usage](#usage)
  * [CLI Commands](#cli-commands)
    * [Fetch Lottery Results](#fetch-lottery-results)
    * [Keep the results up to date](#keep-the-results-up-to-date)
    * [Export Lottery Results](#export-lottery-results)
  * [API Endpoints](#api-endpoints)
    * [Fetch the lottery results from the source](#fetch-the-lottery-results-from-the-source)
    * [Export the lottery results](#export-the-lottery-results)
    * [Get the draw dates](#get-the-draw-dates)
    * [Get the draw data](#get-the-draw-data)
    * [Get the most drawn numbers](#get-the-most-drawn-numbers)
    * [Get the least drawn numbers](#get-the-least-drawn-numbers)
    * [Get the prizes distribution](#get-the-prizes-distribution)
    * [Get the total prize fund](#get-the-total-prize-fund)
    * [Get the total winners](#get-the-total-winners)
    * [Get not drawn numbers](#get-not-drawn-numbers)
    * [Generate random numbers](#generate-random-numbers)
  * [Eloquent Models](#eloquent-models)
  * [Custom Controllers](#custom-controllers)
* [Upgrading from 0.2](#upgrading-from-02)
* [Upgrading from 0.1](#upgrading-from-01)
* [Testing](#testing)
* [Uninstallation](#uninstallation)
* [License](#license)
* [Disclaimer](#disclaimer)
* [Gambling problems](#the-gambling-problems-can-be-solved)

## Requirements
* PHP >= 8.3
* [Laravel](https://github.com/laravel/laravel) 11, 12 or 13
* the [DOM](https://www.php.net/manual/en/book.dom.php) PHP extension

## Installation

Install the package via Composer. Laravel will automatically register it:

```bash
composer require liviu-hariton/loto-ro
```

Publish and run the migrations. They create the `lotoro_draws`, `lotoro_results` and `lotoro_totals` tables:

```bash
php artisan vendor:publish --tag="loto-ro-migrations"
php artisan migrate
```

Fetch some results, for example all the draws from 2024:

```bash
php artisan lotoro:fetch --type=all --from-year=2024 --to-year=2024 --to-month=12
```

## Configuration

### Routes

The package registers its [routes](#api-endpoints) automatically. To change this, run the installation command:

```bash
php artisan lotoro:install
```

It publishes the configuration file, `config/lotoro.php`, and asks you if you want to:

* register the routes automatically
* or publish them in `routes/lotoro_routes.php`, where you can customize them. The package loads this file, you don't have to include it
* or none of these. In this case, define only the routes that you need in your own files. Use [the default ones](routes/web.php) as a model

### Access to the routes

The two routes that fetch data from the official source, `/lotoro-649` and `/lotoro-540`, are available only to the **authenticated users**, because a single call can start hundreds of requests to the source. The guests are redirected to your login page, or get a `401` response if they ask for JSON. These routes use POST, so Laravel's [CSRF protection](https://laravel.com/docs/csrf) also applies to them: a request without a valid token gets a `419` response. The other routes are public and only read data.

You can change the middleware in `config/lotoro.php`:

```php
// all the automatically registered routes
'middleware' => ['throttle:60,1'],

// only the routes that fetch data from the source, automatically registered or published
'fetch_middleware' => ['web', 'auth'],
```

For example, use `['auth:sanctum']` as `fetch_middleware` if you call these routes with API tokens. In this case, no CSRF token is needed. The `lotoro:fetch` command doesn't need authentication.

If your website is public, consider a `middleware` for the other routes too: `/lotoro-export` can return the whole history in a single response.

If you don't have a `config/lotoro.php` file, publish it with:

```bash
php artisan vendor:publish --tag="loto-ro-config"
```

## Usage

### CLI Commands

#### Fetch Lottery Results

```bash
php artisan lotoro:fetch --type=649 --from-year=2000 --to-year=2020 --to-month=12
```

The command accepts the following options:

* `--type`: The draw type, `649`, `540` or `all`, **mandatory**
* `--from-year`: The year from which to fetch data (4 digits), optional. Default is 1998
* `--from-month`: The month from which to fetch data (1-12), optional. Default is 1 (January)
* `--to-year`: The year to fetch data up to (4 digits), optional. Default is the current year
* `--to-month`: The month to fetch data up to (1-12), optional. Default is the current month

The source is read month by month, so the complete history takes several hundred requests for each game type. Fetch it once, then only the recent months.

The draws that you already have are updated, not duplicated. If some months can't be fetched, the command continues with the others, lists the failed ones at the end and returns a non-zero exit code.

#### Keep the results up to date

[Schedule](https://laravel.com/docs/scheduling) the command in your `routes/console.php` file. This example also reads the previous month, so that a draw from its last day is not missed:

```php
use Illuminate\Support\Facades\Schedule;

$from = now()->subMonthNoOverflow();

Schedule::command('lotoro:fetch', [
    '--type' => 'all',
    '--from-year' => $from->year,
    '--from-month' => $from->month,
])->dailyAt('23:30');
```

#### Export Lottery Results

```bash
php artisan lotoro:export --type=649 --from-year=2000 --to-year=2020 --to-month=12 --format=CSV
```

The command accepts the following options:

* `--type`: The draw type, `649` or `540`, optional. Default is both
* `--from-year`: The first year to export (4 digits), optional. Default is 1998
* `--from-month`: The first month to export (1-12), optional. Default is 1 (January)
* `--to-year`: The last year to export (4 digits), optional. Default is the current year
* `--to-month`: The last month to export (1-12), optional. Default is 12 (December)
* `--format`: `JSON` or `CSV`, optional. Default is **JSON**
* `--mode`: `save` or `view`, optional. Default is **save**
  * `save` writes the `lotoro_data.json` or `lotoro_data.csv` file in the `storage/app/exports` directory
  * `view` prints the data

The winners are exported as they are published: `82.457` means 82,457 winners, and `REPORT` means that nobody won and the prize was carried over.

Sample data for the **JSON format**:

```json
[
  {
    "draw_type": "6/49",
    "special": false,
    "date": "1998-01-04",
    "numbers": [
      "17",
      "23",
      "5",
      "35",
      "34",
      "24"
    ],
    "results": [
      {
        "category": "I (6/6)",
        "winners": "11",
        "prize": 36669.0941,
        "report": 0
      },
      {
        "category": "II (5/6)",
        "winners": "1.511",
        "prize": 336.4935,
        "report": 0
      },
      {
        "category": "III (4/6)",
        "winners": "82.457",
        "prize": 6.0448,
        "report": 0
      },
      {
        "category": "IV (3/6)",
        "winners": "REPORT",
        "prize": 0,
        "report": 0
      }
    ],
    "total_prize": 1410243.4298
  }
]
```

Sample data for the **CSV format**:

```csv
"Draw Date",Numbers,Category,Winners,Prize,Report,"Total Prize Fund","Draw Type",Special
1998-01-04,"17,23,5,35,34,24","I (6/6)",11,36669.0941,0,,6/49,0
1998-01-04,"17,23,5,35,34,24","II (5/6)",1.511,336.4935,0,,6/49,0
1998-01-04,"17,23,5,35,34,24","III (4/6)",82.457,6.0448,0,,6/49,0
1998-01-04,"17,23,5,35,34,24","IV (3/6)",REPORT,0,0,,6/49,0
1998-01-04,"17,23,5,35,34,24",,,,,1410243.4298,6/49,0
```

### API Endpoints

The endpoints that fetch data from the source use POST requests, all the others use GET. You can try them with the [sample Postman collection](LotoRo.postman_collection.json).

| Endpoint | Returns |
|---|---|
| `POST` [`/lotoro-649`, `/lotoro-540`](#fetch-the-lottery-results-from-the-source) | Fetches the results from the source, **authenticated users only** |
| [`/lotoro-export`](#export-the-lottery-results) | All the data, as JSON or CSV |
| [`/lotoro-draws`](#get-the-draw-dates) | The draw dates |
| [`/lotoro-draw`](#get-the-draw-data) | A draw, with its results |
| [`/lotoro-most-drawn-numbers`](#get-the-most-drawn-numbers) | The most drawn numbers |
| [`/lotoro-least-drawn-numbers`](#get-the-least-drawn-numbers) | The least drawn numbers |
| [`/lotoro-prizes-distribution`](#get-the-prizes-distribution) | The amount paid for each category |
| [`/lotoro-total-prize-fund`](#get-the-total-prize-fund) | The total prize fund |
| [`/lotoro-total-winners`](#get-the-total-winners) | The winners and the average prize for each category |
| [`/lotoro-not-drawn-numbers`](#get-not-drawn-numbers) | The numbers that were not drawn |
| [`/lotoro-generate-numbers`](#generate-random-numbers) | Random numbers |

The `draw_type` parameter accepts `649` or `6/49`, and `540` or `5/40`. An invalid draw type, year, month, format or mode returns the status `422` and a JSON response with a `message`.

All the amounts are in the current Romanian LEU. The statistics include the special draws.

#### Fetch the lottery results from the source

Endpoint: `POST /lotoro-649` or `POST /lotoro-540`, for [authenticated users](#access-to-the-routes) only

Available parameters:

* `from-year`: The year from which to fetch data (4 digits), optional. Default is 1998
* `from-month`: The month from which to fetch data (1-12), optional. Default is 1 (January)
* `to-year`: The year to fetch data up to (4 digits), optional. Default is the current year
* `to-month`: The month to fetch data up to (1-12), optional. Default is the current month

With the default middleware, the request also needs a CSRF token, for example:

```blade
<form method="POST" action="{{ route('lotoro-649') }}">
    @csrf
    <input type="hidden" name="from-year" value="{{ now()->year }}">
    <button>Fetch the 6/49 results from this year</button>
</form>
```

Use short periods here. For longer ones, the [command](#fetch-lottery-results) is a better choice, because it is not limited by the request timeout.

Response sample:

```json
{
  "message": "6/49 Lottery results fetched successfully.",
  "draws": 9,
  "failed": []
}
```

If some months can't be fetched, the response has the status `502` and `failed` lists them, for example `["2024-01"]`.

#### Export the lottery results

Endpoint: `/lotoro-export`

Available parameters:

* `draw_type`: The draw type (649 or 540), optional. Default is both
* `from-year`: The first year to export (4 digits), optional. Default is 1998
* `from-month`: The first month to export (1-12), optional. Default is 1 (January)
* `to-year`: The last year to export (4 digits), optional. Default is the current year
* `to-month`: The last month to export (1-12), optional. Default is 12 (December)
* `format`: `JSON` or `CSV`, optional. Default is **JSON**
* `mode`: `download` or `view`, optional. Default is **download**. To save the file on your disk, use the [command](#export-lottery-results)

The data has the same structure as in the [export command](#export-lottery-results).

#### Get the draw dates

The dates of the stored draws, the most recent first.

Endpoint: `/lotoro-draws`

Available parameters:

* `from-date`: The start of the period (YYYY-MM-DD), optional. Default is 1998-01-01
* `to-date`: The end of the period (YYYY-MM-DD), optional. Default is the current date
* `draw_type`: The draw type (649 or 540), optional. Default is both

Response sample:

```json
[
  "1998-01-25",
  "1998-01-18",
  "1998-01-11",
  "1998-01-04"
]
```

#### Get the draw data

A draw with its results.

Endpoint: `/lotoro-draw`

Available parameters:

* `draw_date`: The date of the draw (YYYY-MM-DD), optional. Default is the current date
* `draw_type`: The draw type (649 or 540), optional. Default is 6/49
* `special`: Set it to `1` to get the special draw that took place on the same date as the regular one, optional

Response sample:

```json
{
  "id": 3,
  "draw_type": "6/49",
  "draw_date": "1998-01-18",
  "special": false,
  "numbers": [
    "16",
    "33",
    "21",
    "8",
    "23",
    "43"
  ],
  "created_at": "2025-01-31T20:38:15.000000Z",
  "updated_at": "2025-02-02T20:33:23.000000Z",
  "results": [
    {
      "id": 9,
      "draw_id": 3,
      "category": "I (6/6)",
      "winners": "4",
      "prize": 41158.5998,
      "report": 0
    },
    {
      "id": 10,
      "draw_id": 3,
      "category": "II (5/6)",
      "winners": "805",
      "prize": 253.51,
      "report": 0
    },
    {
      "id": 11,
      "draw_id": 3,
      "category": "III (4/6)",
      "winners": "41.233",
      "prize": 4.9493,
      "report": 0
    },
    {
      "id": 12,
      "draw_id": 3,
      "category": "IV (3/6)",
      "winners": "REPORT",
      "prize": 0,
      "report": 0
    }
  ],
  "total": {
    "id": 3,
    "draw_id": 3,
    "total_prize": 572785.5338
  }
}
```

#### Get the most drawn numbers

How many times each number was drawn, for the most drawn ones.

Endpoint: `/lotoro-most-drawn-numbers`

Available parameters:

* `from-date`: The start of the period (YYYY-MM-DD), optional. Default is 1998-01-01
* `to-date`: The end of the period (YYYY-MM-DD), optional. Default is the current date
* `draw_type`: The draw type (649 or 540), optional. Default is 6/49
* `limit`: How many numbers to return, optional. Default is 6

Response sample:

```json
{
  "23": 2,
  "27": 2,
  "17": 1,
  "5": 1,
  "35": 1,
  "34": 1
}
```

#### Get the least drawn numbers

How many times each number was drawn, for the least drawn ones. The numbers that were never drawn in the period are [not included](#get-not-drawn-numbers).

Endpoint: `/lotoro-least-drawn-numbers`

Available parameters:

* `from-date`: The start of the period (YYYY-MM-DD), optional. Default is 1998-01-01
* `to-date`: The end of the period (YYYY-MM-DD), optional. Default is the current date
* `draw_type`: The draw type (649 or 540), optional. Default is 6/49
* `limit`: How many numbers to return, optional. Default is 6

Response sample:

```json
{
  "32": 1,
  "24": 1,
  "34": 1,
  "35": 1,
  "5": 1,
  "17": 1
}
```

#### Get the prizes distribution

The amount paid for each category: the number of winners multiplied by the prize of each winner. The prizes that nobody won are not included.

Endpoint: `/lotoro-prizes-distribution`

Available parameters:

* `from-date`: The start of the period (YYYY-MM-DD), optional. Default is 1998-01-01
* `to-date`: The end of the period (YYYY-MM-DD), optional. Default is the current date
* `draw_type`: The draw type (649 or 540), optional. Default is 6/49

Response sample:

```json
[
  {
    "category": "II (5/6)",
    "amount": 978416.32
  },
  {
    "category": "III (4/6)",
    "amount": 968407.15
  },
  {
    "category": "I (6/6)",
    "amount": 567994.43
  },
  {
    "category": "IV (3/6)",
    "amount": 0
  }
]
```

#### Get the total prize fund

The sum of the prize funds announced for each draw. It also includes the amounts carried over from the previous draws, so it can be higher than the amount paid.

Endpoint: `/lotoro-total-prize-fund`

Available parameters:

* `from-date`: The start of the period (YYYY-MM-DD), optional. Default is 1998-01-01
* `to-date`: The end of the period (YYYY-MM-DD), optional. Default is the current date
* `draw_type`: The draw type (649 or 540), optional. Default is 6/49

Response sample:

```json
[
  "2647776.87"
]
```

#### Get the total winners

The number of winners for each category. `prize_per_winner` is the average of the prizes that were won.

Endpoint: `/lotoro-total-winners`

Available parameters:

* `from-date`: The start of the period (YYYY-MM-DD), optional. Default is 1998-01-01
* `to-date`: The end of the period (YYYY-MM-DD), optional. Default is the current date
* `draw_type`: The draw type (649 or 540), optional. Default is 6/49

Response sample:

```json
{
  "total_winners": 175966,
  "winners_with_prizes": [
    {
      "category": "I (6/6)",
      "total_winners": 15,
      "prize_per_winner": "37866.30"
    },
    {
      "category": "II (5/6)",
      "total_winners": 3196,
      "prize_per_winner": "306.14"
    },
    {
      "category": "III (4/6)",
      "total_winners": 172755,
      "prize_per_winner": "5.61"
    },
    {
      "category": "IV (3/6)",
      "total_winners": 0,
      "prize_per_winner": 0
    }
  ]
}
```

#### Get not drawn numbers

The numbers that were not drawn in the period.

Endpoint: `/lotoro-not-drawn-numbers`

Available parameters:

* `from-date`: The start of the period (YYYY-MM-DD), optional. Default is 1998-01-01
* `to-date`: The end of the period (YYYY-MM-DD), optional. Default is the current date
* `draw_type`: The draw type (649 or 540), optional. Default is 6/49

Response sample:

```json
[
  2,
  3,
  4,
  6,
  7,
  9,
  10,
  11,
  14,
  15,
  18,
  19,
  22,
  25,
  31,
  36,
  37,
  38,
  39,
  40,
  41,
  42,
  44,
  45,
  47,
  48,
  49
]
```

#### Generate random numbers

Six random numbers for a draw type. All the numbers have the same chance to be generated.

Endpoint: `/lotoro-generate-numbers`

Available parameters:

* `draw_type`: The draw type (649 or 540), optional. Default is 6/49
* `probability`: Set it to `1` to also get the probability of the generated numbers, computed from the stored draws, optional
* `from-date`: With `probability`, the start of the period (YYYY-MM-DD), optional. Default is 1998-01-01
* `to-date`: With `probability`, the end of the period (YYYY-MM-DD), optional. Default is the current date

Response sample:

```json
[
  17,
  47,
  35,
  40,
  46,
  2
]
```

Response sample with `probability`:

```json
{
  "numbers": [
    30,
    27,
    9,
    3,
    47,
    11
  ],
  "probability": 3.964734314986958e-11
}
```

### Eloquent Models

You can also use the models directly:

```php
use LHDev\LotoRo\Enums\LotoDrawType;
use LHDev\LotoRo\Models\LotoRoDraw;

$draw = LotoRoDraw::with(['results', 'total'])
    ->where('draw_type', LotoDrawType::LOTO_649)
    ->latest('draw_date')
    ->first();

$draw->numbers_array; // ['12', '17', '9', '25', '38', '29']
$draw->special; // false
$draw->total->total_prize; // 1910704.0
```

The amounts are stored as they were published. For the draws from before July 2005, call `$draw->applyDenomination()` to convert the loaded results and total to the current LEU. Don't save the models after that.

### Custom Controllers

You can call the package's controller from your own ones. This example gets the dates of the 6/49 draws from 1998:

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use LHDev\LotoRo\Http\Controllers\LotoRo;

class Testing extends Controller
{
    public function test(Request $request)
    {
        $lotoRo = new LotoRo();

        $data = [
            'to-date' => '1998-12-31',
            'draw_type' => '649',
        ];

        $request->replace($data);

        $draw_dates = json_decode($lotoRo->getDrawsDates($request)->content(), true);

        dump($draw_dates);
    }
}
```

## Upgrading from 0.2

There are no new migrations. Check if these changes affect your application:

* `/lotoro-649` and `/lotoro-540` accept only POST requests and, with the default middleware, they need a CSRF token. If you have published the routes, your `routes/lotoro_routes.php` file is not changed, so replace `Route::get` with `Route::post` for these two routes
* `/lotoro-export` no longer accepts `mode=save`. Use the `lotoro:export` command to save the file on your disk. The same applies if you call the `exportData` method from your own controllers

## Upgrading from 0.1

1. Update the package, then publish and run the new migration. The ones that you have already published are skipped:

```bash
composer require liviu-hariton/loto-ro:^0.3
php artisan vendor:publish --tag="loto-ro-migrations"
php artisan migrate
```

2. Fetch the history again, to correct the data that was already saved. This restores the regular draws that were overwritten by the special ones from the same date, and the decimals that were missing from the prizes:

```bash
php artisan lotoro:fetch --type=all
```

3. Check if these changes affect your application:

* `/lotoro-649` and `/lotoro-540` now use POST and require an [authenticated user](#access-to-the-routes). If you have published the routes, your `routes/lotoro_routes.php` file is not changed, so update these routes yourself:

```php
Route::middleware(config('lotoro.fetch_middleware'))->group(function() {
    Route::post('/lotoro-649', [LotoRo::class, 'fetch649'])->name('lotoro-649');
    Route::post('/lotoro-540', [LotoRo::class, 'fetch540'])->name('lotoro-540');
});
```

* `/lotoro-prizes-distribution` returns the amount paid to all the winners of a category. Before, it returned the sum of the prizes for a single winner, including the ones that nobody won
* `/lotoro-total-winners` returns the correct totals and averages, so its values are different
* an invalid `draw_type`, period, `format` or `mode` returns the status `422`
* `/lotoro-export` no longer accepts `mode=save`. Use the `lotoro:export` command to save the file on your disk
* the exported data also contains the draw type and the special draw flag. In the CSV files, they are the last two columns
* the package's controller no longer extends the `App\Http\Controllers\Controller` class of your application

## Testing

```bash
composer install
composer test
```

The tests use saved pages, they don't connect to the source.

## Uninstallation

```bash
composer remove liviu-hariton/loto-ro
```

Also, remove the files that were published in your Laravel application:
* `/config/lotoro.php`
* `/routes/lotoro_routes.php`
* `/database/migrations/[Y_m_d_His]_create_lotoro_tables.php`
* `/database/migrations/[Y_m_d_His]_add_special_to_lotoro_draws_table.php`

The `lotoro_results`, `lotoro_totals` and `lotoro_draws` tables remain in your database until you drop them.

## License
This library is licensed under the MIT License. See the [LICENSE](LICENSE.md) file for more details.

## Disclaimer
I am not affiliated with the Romanian Lottery institution. This package is a personal project and is not endorsed by or associated with the official lottery organization. It was developed for educational purposes only and as a demonstration of Laravel package development. See the [DISCLAIMER](DISCLAIMER.md) file for more details.

## The gambling problems can be solved
Gambling is a form of entertainment, but it can become a problem if you lose control. [Find out how you can get help](GAMBLING_ADDICTION.md).

You can find more details about the Romanian Lottery on the [official website](https://www.loto.ro/).
