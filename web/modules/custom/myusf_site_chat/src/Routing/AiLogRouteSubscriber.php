<?php

namespace Drupal\myusf_site_chat\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\myusf_site_chat\Controller\AiLogThreadController;
use Symfony\Component\Routing\RouteCollection;

/**
 * Extends the existing, permission-protected AI Logging thread pages.
 */
final class AiLogRouteSubscriber extends RouteSubscriberBase {

  protected function alterRoutes(RouteCollection $collection): void {
    foreach (['entity.ai_log.threads' => 'listThreads', 'entity.ai_log.thread' => 'viewThread'] as $name => $method) {
      if ($route = $collection->get($name)) {
        $route->setDefault('_controller', '\\' . AiLogThreadController::class . '::' . $method);
      }
    }
  }

}
