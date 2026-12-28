<?php

namespace LHDev\LotoRo\Support;

use DateTimeImmutable;
use DOMDocument;
use DOMNode;
use DOMXPath;
use RuntimeException;

/**
 * Turns a results page from loto.ro into plain arrays.
 */
class ResultsParser
{
    /**
     * The CSS classes used to extract the data from the HTML response.
     */
    private const string _DRAWS_CONTAINER_CSS_CLASS = 'rezultate-extrageri-content';
    private const string _SPECIAL_DRAW_CSS_CLASS = 'resultspecialDiv';
    private const string _DRAW_DATE_CONTAINER_CSS_CLASS = 'button-open-details';
    private const string _DRAW_NUMBERS_CONTAINER_CSS_CLASS = 'numere-extrase';
    private const string _DRAW_RESULTS_TABLE_CSS_CLASS = 'results-table';
    private const string _DRAW_TOTAL_TEXT_INFO = 'Fond total de castiguri:';

    /**
     * Parse a results page. The draws are returned in chronological order.
     *
     * @param string $html
     * @return array<int, array{date: string, special: bool, numbers: int[], results: array, total: float|null}>
     */
    public function parse(string $html): array
    {
        if(trim($html) === '') {
            throw new RuntimeException('The results page is empty.');
        }

        $previous = libxml_use_internal_errors(true);

        $dom = new DOMDocument();
        $dom->loadHTML($html);

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $draws = [];

        foreach($xpath->query("//div[contains(@class, '".self::_DRAWS_CONTAINER_CSS_CLASS."')]") as $container) {
            $numbers = $this->extractNumbers($xpath, $container);

            // the "Noroc" side games use the same markup, but have no drawn balls
            if(count($numbers) === 0) {
                continue;
            }

            $draws[] = [
                'date' => $this->extractDate($xpath, $container),
                'special' => str_contains($container->getAttribute('class'), self::_SPECIAL_DRAW_CSS_CLASS),
                'numbers' => $numbers,
                ...$this->extractTableData($xpath, $container),
            ];
        }

        return array_reverse($draws);
    }

    /**
     * Convert an amount in Romanian notation (1.204.716,50) to a float.
     * A dash means zero, an empty cell means that there is no value.
     */
    public static function parseAmount(string $value): ?float
    {
        $value = trim($value);

        return $value === '' ? null : (float)str_replace(['.', ','], ['', '.'], $value);
    }

    /**
     * Convert a winners count in Romanian notation (82.457) to an integer.
     * "REPORT" means that there were no winners.
     */
    public static function parseWinners(?string $value): int
    {
        return (int)str_replace('.', '', trim((string)$value));
    }

    private function extractDate(DOMXPath $xpath, DOMNode $container): string
    {
        $node = $xpath->query(".//div[contains(@class, '".self::_DRAW_DATE_CONTAINER_CSS_CLASS."')]//span", $container)->item(0);
        $text = trim($node?->nodeValue ?? '');
        $date = DateTimeImmutable::createFromFormat('!d.m.Y', $text);

        if($date === false) {
            throw new RuntimeException("Unexpected draw date \"$text\" in the results page.");
        }

        return $date->format('Y-m-d');
    }

    /**
     * @return int[]
     */
    private function extractNumbers(DOMXPath $xpath, DOMNode $container): array
    {
        $numbers = [];

        // each number is an image: /path/to/17.png
        foreach($xpath->query(".//div[contains(@class, '".self::_DRAW_NUMBERS_CONTAINER_CSS_CLASS."')]//img", $container) as $img) {
            if(preg_match('/\/(\d+)\.png$/', $img->getAttribute('src'), $matches)) {
                $numbers[] = (int)$matches[1];
            }
        }

        return $numbers;
    }

    /**
     * @return array{results: array, total: float|null}
     */
    private function extractTableData(DOMXPath $xpath, DOMNode $container): array
    {
        $results = [];
        $total = null;

        foreach($xpath->query(".//table[contains(@class, '".self::_DRAW_RESULTS_TABLE_CSS_CLASS."')]//tbody/tr", $container) as $row) {
            $cells = $row->getElementsByTagName('td');

            if($cells->length === 4) {
                $results[] = [
                    'category' => trim($cells->item(0)->nodeValue),
                    'winners' => trim($cells->item(1)->nodeValue),
                    'prize' => self::parseAmount($cells->item(2)->nodeValue),
                    'report' => self::parseAmount($cells->item(3)->nodeValue),
                ];
            } elseif($cells->length === 1 && str_contains($cells->item(0)->nodeValue, self::_DRAW_TOTAL_TEXT_INFO)) {
                $total = self::parseAmount(str_replace(self::_DRAW_TOTAL_TEXT_INFO, '', $cells->item(0)->nodeValue));
            }
        }

        return ['results' => $results, 'total' => $total];
    }
}
