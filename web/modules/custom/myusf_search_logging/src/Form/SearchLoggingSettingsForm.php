<?php

declare(strict_types=1);

namespace Drupal\myusf_search_logging\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Controls regular Solr query logging and retention.
 */
final class SearchLoggingSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'myusf_search_logging_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['myusf_search_logging.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable sitewide Solr search logging'),
      '#config_target' => 'myusf_search_logging.settings:enabled',
    ];
    $form['max_entries'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum number of log entries'),
      '#min' => 0,
      '#step' => 1,
      '#required' => TRUE,
      '#config_target' => 'myusf_search_logging.settings:max_entries',
      '#description' => $this->t('Older entries are removed during cron. Enter 0 for unlimited retention.'),
    ];
    $form['max_age'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum log age in days'),
      '#min' => 0,
      '#step' => 1,
      '#required' => TRUE,
      '#config_target' => 'myusf_search_logging.settings:max_age',
      '#description' => $this->t('Older entries are removed during cron. Enter 0 for unlimited retention.'),
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);
    // Clear previously cached search pages when logging is changed.
    \Drupal::service('cache_tags.invalidator')->invalidateTags(['config:views.view.sitewide_search']);
  }

}
