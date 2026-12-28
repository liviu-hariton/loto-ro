<?php

namespace LHDev\LotoRo\Http\Controllers;

use Closure;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LHDev\LotoRo\Enums\LotoDrawType;
use LHDev\LotoRo\Models\LotoRoDraw;
use LHDev\LotoRo\Models\LotoRoResult;
use LHDev\LotoRo\Models\LotoRoTotal;
use LHDev\LotoRo\Support\ResultsParser;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class LotoRo extends Controller
{
    /**
     * URL for 6/49 lottery game results.
     */
    private const string _LOTO_649_URL = 'https://www.loto.ro/loto-new/newLotoSiteNexioFinalVersion/web/app2.php/jocuri/649_si_noroc/rezultate_extragere.html';

    /**
     * URL for 5/40 lottery game results.
     */
    private const string _LOTO_540_URL = 'https://www.loto.ro/loto-new/newLotoSiteNexioFinalVersion/web/app2.php/jocuri/540_si_super_noroc/rezultate_extrageri.html';

    /**
     * The history of the lottery results starts from January 1998
     */
    private const int _START_YEAR = 1998;
    private const int _START_MONTH = 1;
    private const string _START_DATE = '1998-01-01';

    /**
     * The parameters to send in the POST request to fetch the data.
     */
    private const string _PARAM_YEAR = 'select-year';
    private const string _PARAM_MONTH = 'select-month';

    /**
     * How many numbers are drawn, for both game types.
     */
    private const int _NUMBERS_PER_DRAW = 6;

    /**
     * The name of the file to export the data to, without the extension.
     */
    private const string _EXPORT_FILE_NAME = 'lotoro_data';
    private const string _EXPORT_FILE_STORAGE = 'app/exports/';

    /**
     * @var int $fy From year
     * @var int $fm From month
     * @var int $ty Up to year
     * @var int $tm Up to month
     */
    private int $fy;
    private int $fm;
    private int $ty;
    private int $tm;

    protected $files;

    /**
     * Receives the progress messages (message, level) instead of the log.
     */
    private ?Closure $progress = null;

    /**
     * Create a new controller instance and set the years and months to fetch data for.
     *
     * @param string|null $from_year
     * @param string|null $from_month
     * @param string|null $to_year
     * @param string|null $to_month
     */
    public function __construct(?string $from_year = null, ?string $from_month = null, ?string $to_year = null, ?string $to_month = null)
    {
        $request = request();

        // anything that is not a number becomes 0 and is rejected when the period is used
        $this->fy = (int)($from_year ?? $request->query('from-year') ?? self::_START_YEAR);
        $this->fm = (int)($from_month ?? $request->query('from-month') ?? self::_START_MONTH);

        $this->ty = (int)($to_year ?? $request->query('to-year') ?? date('Y'));
        $this->tm = (int)($to_month ?? $request->query('to-month') ?? date('n'));

        $this->files = new Filesystem;
    }

    /**
     * Send the progress messages to a callback instead of the log.
     *
     * @param Closure(string $message, string $level): void $callback
     * @return $this
     */
    public function onProgress(Closure $callback): static
    {
        $this->progress = $callback;

        return $this;
    }

    /**
     * Fetch the 6/49 lottery results.
     */
    public function fetch649(): JsonResponse
    {
        return $this->fetchData(self::_LOTO_649_URL, LotoDrawType::LOTO_649);
    }

    /**
     * Fetch the 5/40 lottery results.
     */
    public function fetch540(): JsonResponse
    {
        return $this->fetchData(self::_LOTO_540_URL, LotoDrawType::LOTO_540);
    }

    /**
     * Fetch data from the given URL and store it, month by month.
     * A month that fails does not stop the others, but it is reported in the response.
     *
     * @param string $url The URL to fetch data from.
     * @param LotoDrawType $drawType The type of lottery draw.
     * @return JsonResponse
     */
    private function fetchData(string $url, LotoDrawType $drawType): JsonResponse
    {
        $this->validatePeriod($this->fy, $this->fm, $this->ty, $this->tm);

        // count the months from year 0, so that the period can be walked with a single loop
        $first = $this->fy * 12 + $this->fm - 1;
        $last = min($this->ty * 12 + $this->tm - 1, (int)date('Y') * 12 + (int)date('n') - 1);

        $parser = new ResultsParser();
        $stored = 0;
        $failed = [];

        for($index = $first; $index <= $last; $index++) {
            $year = intdiv($index, 12);
            $month = $index % 12 + 1;
            $period = sprintf('%d-%02d', $year, $month);

            try {
                // make a POST request to the URL with the year and month as parameters
                $response = Http::asForm()->timeout(10)->post($url, [
                    self::_PARAM_YEAR => $year,
                    self::_PARAM_MONTH => $month,
                ]);

                if(!$response->successful()) {
                    throw new RuntimeException('Request failed with status: '.$response->status());
                }

                $draws = $parser->parse($response->body());
            } catch(Exception $e) {
                $failed[] = $period;

                $this->report("$drawType->value $period failed: ".$e->getMessage(), 'error');

                continue;
            }

            // outside the try block: a database error affects all the months, so it has to stop the loop
            $this->storeData($drawType, $draws);

            $stored += count($draws);

            $this->report("$drawType->value $period: ".count($draws).' draws');
        }

        return response()->json([
            'message' => $failed === []
                ? "$drawType->value Lottery results fetched successfully."
                : "$drawType->value Lottery results could not be fetched for: ".implode(', ', $failed),
            'draws' => $stored,
            'failed' => $failed,
        ], $failed === [] ? 200 : 502);
    }

    /**
     * Send a progress message to the callback, if there is one, or to the log.
     *
     * @param string $message
     * @param string $level The log level (default is 'info').
     */
    private function report(string $message, string $level = 'info'): void
    {
        if($this->progress) {
            ($this->progress)($message, $level);
        } else {
            Log::log($level, $message);
        }
    }

    /**
     * Store the extracted data in the database (or update it if it's already there).
     *
     * @param LotoDrawType $drawType The type of lottery draw.
     * @param array $draws The draws returned by the parser.
     */
    private function storeData(LotoDrawType $drawType, array $draws): void
    {
        foreach($draws as $data) {
            $draw = LotoRoDraw::updateOrCreate(
                [
                    'draw_type' => $drawType->value,
                    'draw_date' => $data['date'],
                    'special' => $data['special'],
                ],
                [
                    'numbers' => implode(',', $data['numbers']),
                ]
            );

            $draw->touch();

            foreach($data['results'] as $result) {
                LotoRoResult::updateOrCreate(
                    [
                        'draw_id' => $draw->id,
                        'category' => $result['category'],
                    ],
                    [
                        'winners' => $result['winners'],
                        'prize' => $result['prize'],
                        'report' => $result['report'],
                    ]
                );
            }

            if($data['total'] !== null) {
                LotoRoTotal::updateOrCreate(['draw_id' => $draw->id], ['total_prize' => $data['total']]);
            }
        }
    }

    /**
     * Export the lottery data as JSON or CSV.
     *
     * All data (default behavior) as JSON: /lotoro-export
     * All data as CSV: /lotoro-export?format=csv
     * Only the 5/40 draws: /lotoro-export?draw_type=540
     * From January 2020 to now: /lotoro-export?from-year=2020&from-month=1
     * From the beginning up to December 2021: /lotoro-export?to-year=2021&to-month=12
     * Exact range (June 2019 - March 2022): /lotoro-export?from-year=2019&from-month=6&to-year=2022&to-month=3
     * From January 2020 to December 2021 as CSV: /lotoro-export?from-year=2020&from-month=1&to-year=2021&to-month=12&format=csv
     * Display the data in the browser: /lotoro-export?from-year=2019&from-month=6&to-year=2019&to-month=8&mode=view
     * Save CSV to disk: /lotoro-export?format=csv&mode=save
     *
     * @param Request $request
     * @return Response
     */
    public function exportData(Request $request): Response
    {
        $fromYear = (int)($request->input('from-year') ?? self::_START_YEAR);
        $fromMonth = (int)($request->input('from-month') ?? self::_START_MONTH);
        $toYear = (int)($request->input('to-year') ?? date('Y'));
        $toMonth = (int)($request->input('to-month') ?? 12);

        $this->validatePeriod($fromYear, $fromMonth, $toYear, $toMonth);

        $format = strtolower($request->input('format') ?? 'json');
        $mode = strtolower($request->input('mode') ?? 'download');

        if(!in_array($format, ['json', 'csv'], true)) {
            $this->reject('The format must be JSON or CSV.');
        }

        if(!in_array($mode, ['view', 'download', 'save'], true)) {
            $this->reject('The mode must be view, download or save.');
        }

        $drawType = $this->drawType($request, null);

        $fromDate = sprintf('%d-%02d-01', $fromYear, $fromMonth);
        $toDate = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $toYear, $toMonth)));

        $draws = LotoRoDraw::whereBetween('draw_date', [$fromDate, $toDate])
            ->when($drawType, fn($query) => $query->where('draw_type', $drawType->value))
            ->with(['results', 'total'])
            ->orderBy('draw_date')
            ->orderBy('id')
            ->get()
            ->each(fn(LotoRoDraw $draw) => $draw->applyDenomination());

        $content = $format === 'csv' ? $this->toCsv($draws) : $this->toJson($draws);

        return $this->deliverExport($content, $format, $mode);
    }

    /**
     * Send the exported content the way it was requested.
     */
    private function deliverExport(string $content, string $format, string $mode): Response
    {
        $fileName = self::_EXPORT_FILE_NAME.'.'.$format;

        if($mode === 'save') {
            $directory = storage_path(self::_EXPORT_FILE_STORAGE);

            $this->files->ensureDirectoryExists($directory);
            $this->files->put($directory.$fileName, $content);

            return response()->json(['message' => 'File saved successfully', 'path' => $directory.$fileName]);
        }

        if($mode === 'view') {
            return response($content, 200, [
                'Content-Type' => $format === 'csv' ? 'text/plain' : 'application/json',
            ]);
        }

        return response()->streamDownload(function() use ($content) {
            echo $content;
        }, $fileName, [
            'Content-Type' => $format === 'csv' ? 'text/csv' : 'application/json',
        ]);
    }

    /**
     * @param Collection<int, LotoRoDraw> $draws
     */
    private function toJson(Collection $draws): string
    {
        return $draws->toBase()->map(fn(LotoRoDraw $draw) => [
            'draw_type' => $draw->draw_type,
            'special' => $draw->special,
            'date' => $draw->draw_date,
            'numbers' => $draw->numbers_array,
            'results' => $draw->results->toBase()->map(fn(LotoRoResult $result) => [
                'category' => $result->category,
                'winners' => $result->winners,
                'prize' => $result->prize,
                'report' => $result->report,
            ]),
            'total_prize' => $draw->total?->total_prize,
        ])->toJson(JSON_PRETTY_PRINT); // Format JSON for readability
    }

    /**
     * @param Collection<int, LotoRoDraw> $draws
     */
    private function toCsv(Collection $draws): string
    {
        // Capture CSV output in memory
        $handle = fopen('php://temp', 'w+');

        $write = fn(array $row) => fputcsv($handle, $row, ',', '"', '');

        $write(['Draw Date', 'Numbers', 'Category', 'Winners', 'Prize', 'Report', 'Total Prize Fund', 'Draw Type', 'Special']);

        foreach($draws as $draw) {
            foreach($draw->results as $result) {
                $write([
                    $draw->draw_date,
                    $draw->numbers,
                    $result->category,
                    $result->winners,
                    $result->prize,
                    $result->report,
                    null, // No total prize on result rows
                    $draw->draw_type,
                    (int)$draw->special,
                ]);
            }

            // Include total prize row separately
            if($draw->total) {
                $write([
                    $draw->draw_date,
                    $draw->numbers,
                    null, null, null, null,
                    $draw->total->total_prize,
                    $draw->draw_type,
                    (int)$draw->special,
                ]);
            }
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    /**
     * Load available draws dates from the database, for both game types if no draw type is given.
     *
     * Example: /lotoro-draws?from-date=2020-01-01&to-date=2021-12-31
     * Example: /lotoro-draws?from-date=2020-01-01&to-date=2021-12-31&draw_type=6/49
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getDrawsDates(Request $request): JsonResponse
    {
        $dates = $this->drawsQuery($request, null)
            ->distinct()
            ->orderBy('draw_date', 'desc')
            ->pluck('draw_date');

        return response()->json($dates);
    }

    /**
     * Load a specific draw from the database.
     *
     * Example: /lotoro-draw?draw_date=2022-01-01
     * Example: /lotoro-draw?draw_date=2022-01-01&draw_type=6/49
     * The special draw that took place on the same date: /lotoro-draw?draw_date=2024-03-10&special=1
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getDraw(Request $request): JsonResponse
    {
        $draw = LotoRoDraw::where('draw_date', $request->input('draw_date') ?? date('Y-m-d'))
            ->where('draw_type', $this->drawType($request)->value)
            ->when($request->boolean('special'), fn($query) => $query->where('special', true))
            ->with(['results', 'total'])
            ->orderBy('special') // the regular draw comes first
            ->first();

        if($draw) {
            $draw->applyDenomination();

            $draw->numbers = $draw->numbers_array; // Accessing the numbers as an array
        }

        return response()->json($draw);
    }

    /**
     * Get the most drawn numbers for a specific draw type and in a given time interval.
     *
     * Example: /lotoro-most-drawn-numbers?from-date=2020-01-01&to-date=2021-12-31&draw_type=6/49&limit=6
     *
     * You will get a structure like this: drawn_number => how many times it was drawn
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getMostDrawnNumbers(Request $request): JsonResponse
    {
        return response()->json(
            $this->countDrawnNumbers($request)->sortDesc()->take($this->limit($request))
        );
    }

    /**
     * Get the least drawn numbers for a specific draw type and in a given time interval.
     *
     * Example: /lotoro-least-drawn-numbers?from-date=2020-01-01&to-date=2021-12-31&draw_type=6/49&limit=6
     *
     * You will get a structure like this: drawn_number => how many times it was drawn
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getLeastDrawnNumbers(Request $request): JsonResponse
    {
        return response()->json(
            $this->countDrawnNumbers($request)->sort()->take($this->limit($request))->reverse()
        );
    }

    /**
     * Get the prizes amount distribution for a specific draw type and in a given time interval.
     * The amount is what was paid to the winners of each category: winners x prize.
     *
     * Example: /lotoro-prizes-distribution?from-date=2020-01-01&to-date=2021-12-31&draw_type=6/49
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getPrizesDistribution(Request $request): JsonResponse
    {
        $amounts = $this->resultsByCategory($request)
            ->map(fn(SupportCollection $results, string $category) => [
                'category' => $category,
                'amount' => round($this->paidAmount($results), 2),
            ])
            ->sortByDesc('amount')
            ->values(); // Reset the keys in JSON response

        return response()->json($amounts);
    }

    /**
     * Get the total prize fund for a specific draw type and in a given time interval.
     *
     * Example: /lotoro-total-prize-fund?from-date=2020-01-01&to-date=2021-12-31&draw_type=6/49
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getPrizeFund(Request $request): JsonResponse
    {
        $amount = $this->drawsQuery($request)
            ->join('lotoro_totals', 'lotoro_totals.draw_id', '=', 'lotoro_draws.id')
            ->selectRaw('SUM('.$this->denominated('lotoro_totals.total_prize').') as amount')
            ->toBase()
            ->value('amount');

        return response()->json([number_format((float)$amount, 2, '.', '')]);
    }

    /**
     * Get the total number of winners for a specific draw type and in a given time interval.
     * The prize per winner is the average of the prizes that were actually won.
     *
     * Example: /lotoro-total-winners?from-date=2020-01-01&to-date=2021-12-31&draw_type=6/49
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getWinners(Request $request): JsonResponse
    {
        $categories = $this->resultsByCategory($request)
            ->map(function(SupportCollection $results, string $category) {
                $winners = $results->sum(fn($result) => ResultsParser::parseWinners($result->winners));

                return [
                    'category' => $category,
                    'total_winners' => $winners,
                    'prize_per_winner' => $winners > 0 ? number_format($this->paidAmount($results) / $winners, 2, '.', '') : 0,
                ];
            })
            ->values(); // Reset the keys in JSON response

        return response()->json([
            'total_winners' => $categories->sum('total_winners'),
            'winners_with_prizes' => $categories,
        ]);
    }

    /**
     * Numbers that were not drawn in a given time interval.
     *
     * Example: /lotoro-not-drawn-numbers?from-date=2020-01-01&to-date=2021-12-31&draw_type=6/49
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getNotDrawnNumbers(Request $request): JsonResponse
    {
        $notDrawn = array_diff(
            range(1, $this->drawType($request)->maxNumber()),
            $this->countDrawnNumbers($request)->keys()->all()
        );

        return response()->json(array_values($notDrawn));
    }

    /**
     * Random numbers generator.
     * If a probability is requested, it is computed for the generated numbers from the stored draws.
     *
     * Example: /lotoro-generate-numbers?draw_type=5/40
     * Example: /lotoro-generate-numbers?probability=1&from-date=2020-01-01&to-date=2021-12-31
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function generateNumbers(Request $request): JsonResponse
    {
        $maxNumber = $this->drawType($request)->maxNumber();

        $numbers = range(1, $maxNumber);
        shuffle($numbers);
        $numbers = array_slice($numbers, 0, self::_NUMBERS_PER_DRAW);

        if(!$request->input('probability')) {
            return response()->json($numbers);
        }

        $counts = $this->countDrawnNumbers($request);
        $total = $counts->sum();

        $probability = 1;

        foreach($numbers as $number) {
            // (number of times the number was drawn + 1) / (total number of drawn numbers + size of the pool)
            $probability *= ($counts->get($number, 0) + 1) / ($total + $maxNumber);
        }

        return response()->json([
            'numbers' => $numbers,
            'probability' => $probability
        ]);
    }

    /**
     * The draws that match the period and the draw type from the request.
     */
    private function drawsQuery(Request $request, ?LotoDrawType $defaultType = LotoDrawType::LOTO_649): Builder
    {
        $drawType = $this->drawType($request, $defaultType);

        return LotoRoDraw::query()
            ->whereBetween('draw_date', [
                $request->input('from-date') ?? self::_START_DATE,
                $request->input('to-date') ?? date('Y-m-d'),
            ])
            ->when($drawType, fn($query) => $query->where('draw_type', $drawType->value));
    }

    /**
     * The winners and the prizes (in the current LEU) of the matching draws, grouped by category.
     */
    private function resultsByCategory(Request $request): SupportCollection
    {
        return $this->drawsQuery($request)
            ->join('lotoro_results', 'lotoro_results.draw_id', '=', 'lotoro_draws.id')
            ->selectRaw('lotoro_results.category as category, lotoro_results.winners as winners, '.$this->denominated('lotoro_results.prize').' as prize')
            ->orderBy('lotoro_results.id')
            ->toBase()
            ->get()
            ->groupBy('category');
    }

    /**
     * The amount paid to the winners. The prizes that nobody won are not included.
     */
    private function paidAmount(SupportCollection $results): float
    {
        return $results->sum(fn($result) => ResultsParser::parseWinners($result->winners) * (float)$result->prize);
    }

    /**
     * How many times each number was drawn: number => count
     */
    private function countDrawnNumbers(Request $request): SupportCollection
    {
        return $this->drawsQuery($request)
            ->pluck('numbers')
            ->flatMap(fn($numbers) => explode(',', $numbers))
            ->map(fn($number) => (int)trim($number))
            ->countBy();
    }

    /**
     * SQL expression that converts an amount column to the current LEU.
     */
    private function denominated(string $column): string
    {
        // the decimal point avoids the integer division on SQLite and PostgreSQL
        return sprintf(
            "CASE WHEN lotoro_draws.draw_date < '%s' THEN %s / %d.0 ELSE %s END",
            LotoRoDraw::DENOMINATION_DATE,
            $column,
            LotoRoDraw::DENOMINATION_FACTOR,
            $column
        );
    }

    /**
     * Read the draw type from the request (649, 540, 6/49 or 5/40).
     */
    private function drawType(Request $request, ?LotoDrawType $default = LotoDrawType::LOTO_649): ?LotoDrawType
    {
        $value = $request->input('draw_type');

        if($value === null || $value === '') {
            return $default;
        }

        return LotoDrawType::fromInput($value) ?? $this->reject('The draw_type must be 649 (6/49) or 540 (5/40).');
    }

    private function limit(Request $request): int
    {
        return max(1, (int)($request->input('limit') ?? 6));
    }

    private function validatePeriod(int $fromYear, int $fromMonth, int $toYear, int $toMonth): void
    {
        foreach([$fromMonth, $toMonth] as $month) {
            if($month < 1 || $month > 12) {
                $this->reject('The months must be between 1 and 12.');
            }
        }

        foreach([$fromYear, $toYear] as $year) {
            if($year < self::_START_YEAR || $year > 9999) {
                $this->reject('The years must have 4 digits, starting with '.self::_START_YEAR.'.');
            }
        }

        if($fromYear * 12 + $fromMonth > $toYear * 12 + $toMonth) {
            $this->reject('The start of the period must be before its end.');
        }
    }

    /**
     * Stop the request with a validation message.
     */
    private function reject(string $message): never
    {
        throw new HttpResponseException(response()->json(['message' => $message], 422));
    }
}
