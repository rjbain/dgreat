<?php

declare(strict_types=1);

namespace Drupal\myusf_search_logging\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\SelectInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stores, retrieves and exports search logs.
 */
final class SearchLogStore {

  private const TABLE = 'myusf_search_log';
  private const BATCH_SIZE = 500;
  private const COLUMNS = [
    'id',
    'created_at_utc',
    'query',
    'total_matches',
    'page',
    'duration_ms',
    'zero_results',
    'result_rank',
    'result_id',
    'result_title',
    'result_url',
    'result_score',
  ];

  public function __construct(
    private readonly Connection $database,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Records one search result page, including pages with zero matches.
   */
  public function record(string $query, int $total, int $page, float $duration, array $results): void {
    $this->database->insert(self::TABLE)->fields([
      'created' => $this->time->getCurrentTime(),
      'query_text' => $query,
      'total_matches' => $total,
      'page' => $page,
      'duration_ms' => $duration,
      'results' => json_encode($results, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ])->execute();
  }

  /**
   * Removes records exceeding the configured retention limits.
   */
  public function prune(): void {
    $config = $this->configFactory->get('myusf_search_logging.settings');
    $age = (int) $config->get('max_age');
    $maximum = (int) $config->get('max_entries');
    if ($age > 0) {
      $this->database->delete(self::TABLE)
        ->condition('created', $this->time->getCurrentTime() - $age * 86400, '<')
        ->execute();
    }
    if ($maximum > 0) {
      $cutoff = $this->database->select(self::TABLE, 'l')->fields('l', ['id'])
        ->orderBy('id', 'DESC')->range($maximum, 1)->execute()->fetchField();
      if ($cutoff !== FALSE) {
        $this->database->delete(self::TABLE)->condition('id', $cutoff, '<=')->execute();
      }
    }
  }

  /**
   * Returns an administration page of matching records.
   */
  public function page(array $filters): array {
    $query = $this->query($filters)->extend(PagerSelectExtender::class)->limit(25);
    $records = [];
    foreach ($query->orderBy('id', 'DESC')->execute() as $row) {
      $records[] = $this->format($row);
    }
    return $records;
  }

  /**
   * Creates a query with date and literal keyword filters.
   */
  private function query(array $filters): SelectInterface {
    $query = $this->database->select(self::TABLE, 'l')->fields('l');
    if (($filters['keyword'] ?? '') !== '') {
      $query->condition('query_text', '%' . $this->database->escapeLike($filters['keyword']) . '%', 'LIKE');
    }
    if (isset($filters['from'])) {
      $query->condition('created', $filters['from'], '>=');
    }
    if (isset($filters['to'])) {
      $query->condition('created', $filters['to'], '<');
    }
    if (!empty($filters['zero_results'])) {
      $query->condition('total_matches', 0);
    }
    return $query;
  }

  /**
   * Converts a stored row to a portable record.
   */
  private function format(object $row): array {
    return [
      'id' => (int) $row->id,
      'created_at_utc' => gmdate('Y-m-d\TH:i:s\Z', (int) $row->created),
      'query' => $row->query_text,
      'total_matches' => (int) $row->total_matches,
      'page' => (int) $row->page,
      'duration_ms' => round((float) $row->duration_ms, 2),
      'zero_results' => (int) $row->total_matches === 0,
      'results' => json_decode($row->results, TRUE, flags: JSON_THROW_ON_ERROR),
    ];
  }

  /**
   * Returns a bounded export snapshot, ordered by log ID.
   */
  private function records(array $filters): \Generator {
    $query = $this->query($filters);
    $maximum = $this->database->select(self::TABLE, 'l')->fields('l', ['id'])
      ->orderBy('id', 'DESC')->range(0, 1)->execute()->fetchField();
    if ($maximum === FALSE) {
      return;
    }
    $query->condition('id', $maximum, '<=');
    $last = 0;
    do {
      $batch = (clone $query)->condition('id', $last, '>')
        ->orderBy('id')->range(0, self::BATCH_SIZE)->execute();
      $count = 0;
      foreach ($batch as $row) {
        $count++;
        $last = (int) $row->id;
        yield $this->format($row);
      }
    } while ($count === self::BATCH_SIZE);
  }

  /**
   * Streams filtered CSV or JSON records.
   */
  public function download(string $format, array $filters): StreamedResponse {
    if (!in_array($format, ['csv', 'json'], TRUE)) {
      throw new \InvalidArgumentException('Unsupported export format.');
    }
    $response = new StreamedResponse(function () use ($format, $filters): void {
      if ($format === 'csv') {
        $output = fopen('php://output', 'wb');
        fputcsv($output, self::COLUMNS, ',', '"', '');
        foreach ($this->records($filters) as $record) {
          $results = $record['results'];
          unset($record['results']);
          $record['zero_results'] = $record['zero_results'] ? 'true' : 'false';
          // Retain searches with no displayed results as one CSV row.
          foreach ($results ?: [[]] as $result) {
            $row = array_merge($record, [
              $result['rank'] ?? '',
              $result['id'] ?? '',
              $result['title'] ?? '',
              $result['url'] ?? '',
              $result['score'] ?? '',
            ]);
            fputcsv($output, array_map($this->csvValue(...), $row), ',', '"', '');
          }
        }
        fclose($output);
        return;
      }
      echo '[';
      $separator = '';
      foreach ($this->records($filters) as $record) {
        echo $separator . json_encode($record, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $separator = ",\n";
      }
      echo "]\n";
    });
    $response->headers->set('Content-Type', $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/json');
    $response->headers->set('Content-Disposition', 'attachment; filename="solr-search-logs-' . gmdate('Y-m-d-His') . '.' . $format . '"');
    $response->headers->set('Cache-Control', 'private, no-store');
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    return $response;
  }

  /**
   * Prevents spreadsheet software from evaluating exported text as formulas.
   */
  private function csvValue(mixed $value): mixed {
    if (is_string($value) && preg_match('/^(?:[\t\r\n]|\s*[=+@-])/u', $value)) {
      return "'" . $value;
    }
    return $value;
  }

}
