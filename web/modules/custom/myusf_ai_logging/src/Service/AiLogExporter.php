<?php

declare(strict_types=1);

namespace Drupal\myusf_ai_logging\Service;

use Drupal\ai_logging\AiLogInterface;
use Drupal\ai_logging\Thread\ThreadRepository;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads complete AI log records in bounded batches.
 */
final class AiLogExporter {

  private const BATCH_SIZE = 500;

  private const COLUMNS = [
    'id',
    'created_at_utc',
    'thread_ids',
    'operation_type',
    'provider',
    'model',
    'tags',
    'prompt',
    'response_text',
    'output_text',
    'tokens_input',
    'tokens_output',
    'tokens_total',
    'tokens_reasoning',
    'tokens_cached',
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThreadRepository $threadRepository,
  ) {}

  /**
   * Builds a private CSV or JSON attachment.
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
          fputcsv($output, array_map($this->csvValue(...), $record), ',', '"', '');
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

    $filename = 'ai-logs-' . gmdate('Y-m-d-His') . '.' . $format;
    $response->headers->set('Content-Type', $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/json');
    $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
    $response->headers->set('Cache-Control', 'private, no-store');
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    return $response;
  }

  /**
   * Yields matching records using ID-based pagination.
   *
   * The maximum ID is captured at the start so ongoing logging cannot extend
   * the download indefinitely. Cron may remove records during the export.
   */
  private function records(array $filters): \Generator {
    $storage = $this->entityTypeManager->getStorage('ai_log');
    $query = $storage->getQuery()->accessCheck(TRUE);
    if (isset($filters['from'])) {
      $query->condition('created', $filters['from'], '>=');
    }
    if (isset($filters['to'])) {
      $query->condition('created', $filters['to'], '<');
    }
    foreach (['provider', 'model'] as $field) {
      if (($filters[$field] ?? '') !== '') {
        $query->condition($field, $filters[$field]);
      }
    }
    if (($filters['thread_id'] ?? '') !== '') {
      $tags = $this->threadRepository->getTagsForThreadId($filters['thread_id']);
      if (!$tags) {
        return;
      }
      $query->condition('tags', $tags, 'IN');
    }

    $latest = (clone $query)->sort('id', 'DESC')->range(0, 1)->execute();
    if (!$latest) {
      return;
    }
    $query->condition('id', (int) max($latest), '<=');
    $last_id = 0;
    do {
      $ids = (clone $query)
        ->condition('id', $last_id, '>')
        ->sort('id', 'ASC')
        ->range(0, self::BATCH_SIZE)
        ->execute();
      if (!$ids) {
        break;
      }
      $logs = $storage->loadMultiple($ids);
      foreach ($ids as $id) {
        if (isset($logs[$id]) && $logs[$id]->access('view')) {
          yield $this->record($logs[$id]);
        }
        $last_id = (int) $id;
      }
      $storage->resetCache($ids);
      unset($logs);
    } while (count($ids) === self::BATCH_SIZE);
  }

  /**
   * Extracts exported fields, preserving complete prompt and reply text.
   */
  private function record(AiLogInterface $log): array {
    $tags = array_column($log->get('tags')->getValue(), 'value');
    $thread_ids = array_values(array_unique(array_filter(
      array_map($this->threadRepository->getThreadIdFromTag(...), $tags),
      static fn (?string $id): bool => $id !== NULL,
    )));
    return [
      'id' => (int) $log->id(),
      'created_at_utc' => gmdate('Y-m-d\TH:i:s\Z', (int) $log->get('created')->value),
      'thread_ids' => $thread_ids,
      'operation_type' => $log->get('operation_type')->value,
      'provider' => $log->get('provider')->value,
      'model' => $log->get('model')->value,
      'tags' => $tags,
      'prompt' => $log->get('prompt')->value,
      'response_text' => $log->get('response_text')->value,
      'output_text' => $log->get('output_text')->value,
      'tokens_input' => $log->get('tokens_input')->value,
      'tokens_output' => $log->get('tokens_output')->value,
      'tokens_total' => $log->get('tokens_total')->value,
      'tokens_reasoning' => $log->get('tokens_reasoning')->value,
      'tokens_cached' => $log->get('tokens_cached')->value,
    ];
  }

  /**
   * Serializes CSV lists and prevents spreadsheet formula execution.
   */
  private function csvValue(mixed $value): mixed {
    if (is_array($value)) {
      return json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    }
    if (is_string($value) && preg_match('/^(?:[\t\r\n]|\s*[=+@-])/u', $value)) {
      return "'" . $value;
    }
    return $value;
  }

}
