<?php

namespace Drupal\login_history\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\Core\Routing\RoutingEvents;
use Symfony\Component\Routing\RouteCollection;

/**
 * Enforces the access check on the per-user login history report routes.
 *
 * The view display "login_history_user_report" overrides the route
 * "login_history.user_report" and replaces its requirements with the access
 * settings of the view. Enforce the access check after Views has altered the
 * routes, so that it applies regardless of the view configuration.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection) {
    $route_names = [
      'login_history.user_report',
      'view.login_history.login_history_user_report',
    ];
    foreach ($route_names as $route_name) {
      if (!$route = $collection->get($route_name)) {
        continue;
      }
      $route->setRequirement('_login_history_user_report_access', 'TRUE');
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    $events = parent::getSubscribedEvents();
    // Run after \Drupal\views\EventSubscriber\RouteSubscriber (-175).
    $events[RoutingEvents::ALTER] = ['onAlterRoutes', -200];
    return $events;
  }

}
