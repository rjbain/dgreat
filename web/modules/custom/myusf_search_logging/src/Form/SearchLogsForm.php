<?php

declare(strict_types=1);

namespace Drupal\myusf_search_logging\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\myusf_search_logging\Service\SearchLogStore;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists, filters and downloads sitewide search logs.
 */
final class SearchLogsForm extends FormBase {

  public function __construct(
    private readonly SearchLogStore $store,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('myusf_search_logging.store'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'myusf_search_logging_logs';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $input = $this->getRequest()->query->all();
    $form['keyword'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Search term contains'),
      '#default_value' => is_string($input['keyword'] ?? NULL) ? $input['keyword'] : '',
    ];
    foreach (['from' => $this->t('Date from (UTC)'), 'to' => $this->t('Date to (UTC)')] as $field => $label) {
      $form[$field] = [
        '#type' => 'date',
        '#title' => $label,
        '#default_value' => $this->validDate($input[$field] ?? NULL) ? $input[$field] : '',
      ];
    }
    $form['zero_results'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Zero-result searches only'),
      '#default_value' => ($input['zero_results'] ?? NULL) === '1',
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['filter'] = [
      '#type' => 'submit',
      '#value' => $this->t('Apply filters'),
      '#name' => 'filter',
    ];
    foreach (['csv' => $this->t('Download CSV'), 'json' => $this->t('Download JSON')] as $format => $label) {
      $form['actions'][$format] = [
        '#type' => 'submit',
        '#value' => $label,
        '#name' => $format,
      ];
    }

    $rows = [];
    foreach ($this->store->page($this->filters($input)) as $record) {
      $results = [];
      foreach ($record['results'] as $result) {
        $results[] = [
          $result['rank'],
          $result['title'],
          $result['url'],
          (string) $result['score'],
        ];
      }
      $details = [
        '#type' => 'details',
        '#title' => $this->formatPlural(count($results), '1 displayed result', '@count displayed results'),
        'results' => [
          '#type' => 'table',
          '#header' => [$this->t('Rank'), $this->t('Title'), $this->t('URL'), $this->t('Score')],
          '#rows' => $results,
          '#empty' => $this->t('No displayed results.'),
        ],
      ];
      $rows[] = [
        $record['created_at_utc'],
        $record['query'],
        $record['page'],
        $record['total_matches'],
        $record['duration_ms'],
        ['data' => $details],
      ];
    }
    $form['logs'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Date (UTC)'),
        $this->t('Search terms'),
        $this->t('Page'),
        $this->t('Total matches'),
        $this->t('Duration (ms)'),
        $this->t('Ranked results'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No matching search logs.'),
    ];
    $form['pager'] = ['#type' => 'pager'];
    $form['#cache']['max-age'] = 0;
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $from = $form_state->getValue('from');
    $to = $form_state->getValue('to');
    foreach (['from' => $from, 'to' => $to] as $field => $value) {
      if ($value && !$this->validDate($value)) {
        $form_state->setErrorByName($field, $this->t('Enter a valid date.'));
      }
    }
    if ($from && $to && $from > $to) {
      $form_state->setErrorByName('to', $this->t('The end date must be on or after the start date.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();
    $action = $form_state->getTriggeringElement()['#name'];
    if (in_array($action, ['csv', 'json'], TRUE)) {
      $form_state->setResponse($this->store->download($action, $this->filters($values)));
      return;
    }
    $query = array_filter(array_intersect_key($values, array_flip(['keyword', 'from', 'to', 'zero_results'])));
    $form_state->setRedirect('myusf_search_logging.logs', [], ['query' => $query]);
  }

  /**
   * Converts a validated date-only input into UTC query bounds.
   */
  private function filters(array $input): array {
    $timezone = new \DateTimeZone('UTC');
    $from = $this->validDate($input['from'] ?? NULL) ? new \DateTimeImmutable($input['from'], $timezone) : NULL;
    $to = $this->validDate($input['to'] ?? NULL) ? new \DateTimeImmutable($input['to'], $timezone) : NULL;
    return [
      'keyword' => is_string($input['keyword'] ?? NULL) ? trim($input['keyword']) : '',
      'from' => $from?->getTimestamp(),
      'to' => $to?->modify('+1 day')->getTimestamp(),
      'zero_results' => in_array($input['zero_results'] ?? NULL, ['1', 1, TRUE], TRUE),
    ];
  }

  /**
   * Checks that a date exists in YYYY-MM-DD format.
   */
  private function validDate(mixed $value): bool {
    return is_string($value) && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
  }

}
