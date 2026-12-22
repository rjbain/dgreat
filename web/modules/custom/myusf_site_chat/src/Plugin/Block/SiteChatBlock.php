<?php

namespace Drupal\myusf_site_chat\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Embeds the MyUSF grounded chatbot directly in a page region.
 */
#[Block(
  id: 'myusf_site_chat_block',
  admin_label: new TranslatableMarkup('MyUSF AI Search Chat'),
  category: new TranslatableMarkup('MyUSF'),
)]
final class SiteChatBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $chat = \Drupal::service('plugin.manager.block')->createInstance('ai_deepchat_block', [
      'chat_processor_plugin' => 'myusf_site_chat',
      'bot_name' => 'MyUSF guide',
      'first_message' => 'What would you like to know about MyUSF? I answer using published site content and link to my sources.',
      'width' => '100%',
      'height' => '600px',
      'placement' => 'content',
      'style_file' => 'module:myusf_site_chat:myusf.yml',
      'stream' => FALSE,
    ])->build();
    $chat['#theme'] = 'myusf_site_chat_widget';
    $chat['#attached']['library'][] = 'myusf_site_chat/scroll';
    return $chat;
  }

}
