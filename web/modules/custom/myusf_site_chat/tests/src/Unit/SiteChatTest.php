<?php

namespace Drupal\Tests\myusf_site_chat\Unit;

use Drupal\ai\Exception\AiUnsafePromptException;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityTypeRepositoryInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\myusf_site_chat\Plugin\ChatProcessor\SiteChat;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api\Query\ResultSetInterface;
use Drupal\search_api\SearchApiException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteChatTest extends TestCase {

  public function testUnsupportedOrInventedCitationsAreRejected(): void {
    $answer = ['supported' => TRUE, 'answer' => 'A supported answer.', 'source_ids' => [1]];
    self::assertTrue(SiteChat::validAnswer($answer, [1, 2]));
    self::assertFalse(SiteChat::validAnswer($answer, [2]));
    $answer['source_ids'] = [];
    self::assertFalse(SiteChat::validAnswer($answer, [1, 2]));
    $answer['source_ids'] = [1];
    $answer['supported'] = FALSE;
    self::assertFalse(SiteChat::validAnswer($answer, [1, 2]));
    self::assertFalse(SiteChat::validAnswer(NULL, [1, 2]));
  }

  #[DataProvider('retryOutcomes')]
  public function testSearchRetriesWithUniversityContext(bool $firstFlagged, bool $retryFlagged, string $expected): void {
    new Settings(['myusf_site_chat_show_usage' => FALSE]);
    $flood = $this->createMock(FloodInterface::class);
    $flood->expects(self::once())->method('isAllowed')->willReturn(TRUE);
    $flood->expects(self::once())->method('register');

    $questions = [];
    $query = $this->createMock(QueryInterface::class);
    $query->expects(self::exactly(2))->method('keys')->willReturnCallback(function ($question) use (&$questions, $query) {
      $questions[] = $question;
      return $query;
    });
    $results = $this->createMock(ResultSetInterface::class);
    $results->method('getResultItems')->willReturn([]);
    $query->expects(self::exactly(2))->method('execute')->willReturnCallback(function () use (&$questions, $results, $firstFlagged, $retryFlagged) {
      if (count($questions) === 1 ? $firstFlagged : $retryFlagged) {
        throw new SearchApiException('Search failed', 0, new AiUnsafePromptException('Flagged'));
      }
      return $results;
    });
    $index = $this->createMock(Index::class);
    $index->method('query')->willReturn($query);
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->with('solr_ai')->willReturn($index);
    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('getStorage')->with('search_api_index')->willReturn($storage);
    $repository = $this->createMock(EntityTypeRepositoryInterface::class);
    $repository->method('getEntityTypeFromClass')->with(Index::class)->willReturn('search_api_index');

    $container = new ContainerBuilder();
    $container->set('flood', $flood);
    $container->set('entity_type.manager', $manager);
    $container->set('entity_type.repository', $repository);
    $container->set('current_user', $this->createMock(AccountInterface::class));
    \Drupal::setContainer($container);
    try {
      $processor = new SiteChat([], 'myusf_site_chat', []);
      $processor->setThreadId('test-thread');
      $processor->setInput(new ChatInput([new ChatMessage('user', 'How can I drop a minor?')]));
      $output = $processor->doExecute();
      self::assertSame($expected, $output->getNormalized()->getText());
      self::assertSame(['How can I drop a minor?', 'MyUSF university information question: How can I drop a minor?'], $questions);
    }
    finally {
      \Drupal::unsetContainer();
    }
  }

  public static function retryOutcomes(): array {
    return [
      'flagged search retries without matching sources' => [TRUE, FALSE, SiteChat::UNKNOWN],
      'retry is also flagged' => [TRUE, TRUE, 'I could not process that question. Please try rephrasing it with more specific university-related terminology.'],
      'unanswered search retries with university context' => [FALSE, FALSE, SiteChat::UNKNOWN],
    ];
  }

}
