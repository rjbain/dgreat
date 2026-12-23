<?php

namespace Drupal\myusf_site_chat\Controller;

use Drupal\ai_logging\Controller\AiLogThreadController as BaseController;
use Drupal\ai_logging\Thread\ThreadCall;
use Drupal\Component\Utility\Unicode;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Adds the stored username and moderation outcome to AI Log Threads.
 */
final class AiLogThreadController extends BaseController {

  public function listThreads(): array {
    $build = parent::listThreads();
    $build['table']['#header'][] = $this->t('Username');
    $build['table']['#header'][] = $this->t('Moderation');
    $thread_ids = [];
    foreach ($build['table']['#rows'] as $row) {
      $thread_ids[] = $row[0]['data']['#url']->getRouteParameters()['thread_id'];
    }
    $metadata = $this->loadThreadMetadata($thread_ids);
    foreach ($build['table']['#rows'] as &$row) {
      $thread_id = $row[0]['data']['#url']->getRouteParameters()['thread_id'];
      $usernames = $metadata[$thread_id]['usernames'] ?? [];
      $outcomes = $metadata[$thread_id]['moderation'] ?? [];
      sort($usernames);
      sort($outcomes);
      $row[] = implode(', ', $usernames);
      $row[] = implode(', ', $outcomes);
      // A thread consisting only of rejected attempts has no chat call.
      if ((string) $row[1] === (string) $this->t('(no question found)')) {
        foreach ($this->threadRepository->loadThreadEntries($thread_id) as $entry) {
          if ($entry->get('operation_type')->value === 'moderation') {
            $row[1] = Unicode::truncate(str_replace("user\n", '', (string) $entry->get('prompt')->value), 120, TRUE, TRUE);
            break;
          }
        }
      }
    }
    unset($row);
    return $build;
  }

  protected function getKindLabel(ThreadCall $call): TranslatableMarkup {
    if ($call->entry->get('operation_type')->value === 'moderation') {
      return $this->t('Moderation outcome');
    }
    return parent::getKindLabel($call);
  }

  /**
   * Reads only the two metadata fields for the threads on the current page.
   */
  private function loadThreadMetadata(array $thread_ids): array {
    if (!$thread_ids) {
      return [];
    }
    $tags = [];
    foreach ($thread_ids as $thread_id) {
      $tags = array_merge($tags, $this->threadRepository->getTagsForThreadId($thread_id));
    }
    if (!$tags) {
      return [];
    }
    $query = \Drupal::database()->select('ai_log__tags', 't');
    $query->join('ai_log', 'l', 'l.id = t.entity_id');
    $query->fields('t', ['tags_value']);
    $query->fields('l', ['myusf_username', 'myusf_moderation']);
    $query->condition('t.tags_value', $tags, 'IN')->distinct();
    $metadata = [];
    foreach ($query->execute() as $entry) {
      $thread_id = $this->threadRepository->getThreadIdFromTag($entry->tags_value);
      if ($entry->myusf_username !== NULL && $entry->myusf_username !== '') {
        $metadata[$thread_id]['usernames'][$entry->myusf_username] = $entry->myusf_username;
      }
      if ($entry->myusf_moderation) {
        $metadata[$thread_id]['moderation'][$entry->myusf_moderation] = $entry->myusf_moderation;
      }
    }
    return $metadata;
  }

  protected function buildSummary(ThreadCall $call): array {
    $summary = parent::buildSummary($call);
    $entry = $call->entry;
    $summary['#meta'] = $this->t('@meta · Username: @username · Moderation: @moderation', [
      '@meta' => $summary['#meta'],
      '@username' => $entry->get('myusf_username')->value ?: $this->t('Not recorded'),
      '@moderation' => $entry->get('myusf_moderation')->value ?: $this->t('Not recorded'),
    ]);
    return $summary;
  }

}
