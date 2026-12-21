<?php

declare(strict_types=1);

namespace Drupal\myusf_ai_logging\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\myusf_ai_logging\Service\AiLogExporter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Collects filters for an AI log download.
 */
final class AiLogExportForm extends FormBase {

  public function __construct(
    private readonly AiLogExporter $exporter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('myusf_ai_logging.export'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'myusf_ai_logging_export';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['format'] = [
      '#type' => 'select',
      '#title' => $this->t('Format'),
      '#options' => ['csv' => 'CSV', 'json' => 'JSON'],
      '#default_value' => 'csv',
      '#required' => TRUE,
    ];
    $form['from'] = [
      '#type' => 'date',
      '#title' => $this->t('Date from'),
      '#description' => $this->t('Inclusive start date (UTC). Leave empty for all earlier logs.'),
    ];
    $form['to'] = [
      '#type' => 'date',
      '#title' => $this->t('Date to'),
      '#description' => $this->t('Inclusive end date (UTC). Leave empty for all later logs.'),
    ];
    $form['provider'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Provider'),
      '#description' => $this->t('Exact provider ID. Leave empty for all providers.'),
    ];
    $form['model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Model'),
      '#description' => $this->t('Exact model ID. Leave empty for all models.'),
    ];
    $form['thread_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Conversation thread ID'),
      '#description' => $this->t('Enter the thread ID without its tag prefix, or leave empty for all conversations.'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Download logs'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (['from', 'to'] as $field) {
      $value = $form_state->getValue($field);
      if ($value && (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))) {
        $form_state->setErrorByName($field, $this->t('Enter a valid date.'));
      }
    }
    $from = $form_state->getValue('from');
    $to = $form_state->getValue('to');
    if ($from && $to && $from > $to) {
      $form_state->setErrorByName('to', $this->t('The end date must be on or after the start date.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();
    $timezone = new \DateTimeZone('UTC');
    $from = $values['from'] ? new \DateTimeImmutable($values['from'], $timezone) : NULL;
    $to = $values['to'] ? new \DateTimeImmutable($values['to'], $timezone) : NULL;
    $filters = [
      'from' => $from?->getTimestamp(),
      'to' => $to?->modify('+1 day')->getTimestamp(),
      'provider' => trim($values['provider']),
      'model' => trim($values['model']),
      'thread_id' => trim($values['thread_id']),
    ];
    $form_state->setResponse($this->exporter->download($values['format'], $filters));
  }

}
