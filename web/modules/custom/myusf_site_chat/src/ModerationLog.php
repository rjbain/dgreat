<?php

namespace Drupal\myusf_site_chat;

/**
 * Records chatbot moderation outcomes that have no normal chat log entry.
 */
final class ModerationLog {

  public static function record(string $question, string $thread_id, string $outcome): void {
    $manager = \Drupal::entityTypeManager();
    if (!$manager->hasDefinition('ai_log')) {
      return;
    }
    $settings = \Drupal::config('ai_logging.settings');
    $tags = ['myusf_site_chat', 'myusf_site_chat_moderation', 'myusf_site_chat_thread_' . $thread_id];
    $normalized_tags = array_map('strtolower', $tags);
    $included = self::parseTags((string) $settings->get('prompt_logging_tags'));
    $excluded = self::parseTags((string) $settings->get('prompt_logging_excluded_tags'));
    if (!$settings->get('prompt_logging') || array_intersect($excluded, $normalized_tags) || ($included && !array_intersect($included, $normalized_tags))) {
      return;
    }
    if ($outcome === 'Passed' && !\Drupal::config('ai_provider_openai.settings')->get('moderation')) {
      return;
    }

    try {
      $default = \Drupal::config('ai.settings')->get('default_providers.moderation');
      $model = ($default['provider_id'] ?? NULL) === 'openai' ? ($default['model_id'] ?? 'omni-moderation-latest') : 'omni-moderation-latest';
      $log = $manager->getStorage('ai_log')->create([
        'bundle' => 'generic',
        'provider' => 'openai',
        'model' => $model,
        'operation_type' => 'moderation',
        'created' => \Drupal::time()->getCurrentTime(),
        'tags' => $tags,
        'prompt' => "user\n" . $question,
      ]);
      if ($log->hasField('myusf_moderation')) {
        $log->set('myusf_moderation', $outcome);
        $log->save();
      }
    }
    catch (\Exception $exception) {
      \Drupal::logger('myusf_site_chat')->error('Could not record the chatbot moderation outcome: @message', ['@message' => $exception->getMessage()]);
    }
  }

  private static function parseTags(string $tags): array {
    return array_filter(array_map(static fn(string $tag): string => strtolower(trim($tag)), explode(',', $tags)));
  }

}
