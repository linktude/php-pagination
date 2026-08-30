<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TimeFrontiers\Helper\PaginationUrlBuilder;

final class PaginationUrlTest extends TestCase {

  public function testUrlBuilderMergesExistingAndExplicitQueryBeforeFragment():void {
    $url = PaginationUrlBuilder::forPage(
      3,
      '/users?sort=name#results',
      'p',
      ['filter' => 'active', 'search' => 'a b']
    );

    self::assertSame('/users?sort=name&filter=active&search=a%20b&p=3#results', $url);
  }

  public function testTargetPageOverridesExistingPageKey():void {
    self::assertSame(
      '/users?page=4&filter=new',
      PaginationUrlBuilder::forPage(4, '/users?page=99&filter=old', 'page', ['filter' => 'new'])
    );
  }

  public function testTraitUrlNeverCopiesRequestGlobalsOrSensitiveParameters():void {
    $previousGet = $_GET;
    $previousServer = $_SERVER;

    try {
      $_GET = [
        'search' => 'private',
        'reset_token' => 'secret',
        'csrf' => 'secret',
      ];
      $_SERVER['REQUEST_URI'] = '/unsafe?signature=secret#fragment';

      $subject = new PaginationHarness();
      self::assertSame('?page=2', $subject->pageUrl(2));
    } finally {
      $_GET = $previousGet;
      $_SERVER = $previousServer;
    }
  }

  public function testNavigationAndMetadataUseExplicitSafeQueryState():void {
    $subject = (new PaginationHarness())
      ->setPerPage(10)
      ->setPage(2)
      ->setTotalCount(25);

    self::assertSame('/items?status=active&p=1#list', $subject->previousPageUrl('/items#list', 'p', ['status' => 'active']));
    self::assertSame('/items?status=active&p=3#list', $subject->nextPageUrl('/items#list', 'p', ['status' => 'active']));

    $meta = $subject->paginationMeta('/items#list', 'p', ['status' => 'active']);
    self::assertSame('/items?status=active&p=1#list', $meta['links']['first']);
    self::assertSame('/items?status=active&p=3#list', $meta['links']['last']);
    self::assertSame('/items?status=active&p=1#list', $meta['links']['prev']);
    self::assertSame('/items?status=active&p=3#list', $meta['links']['next']);
  }

  public function testEmptyAndBoundaryNavigationLinksAreNull():void {
    $empty = new PaginationHarness();
    self::assertNull($empty->previousPageUrl('/items'));
    self::assertNull($empty->nextPageUrl('/items'));

    $last = (new PaginationHarness())->setPage(3)->setTotalCount(50);
    self::assertNull($last->nextPageUrl('/items'));
  }

  public function testInvalidPageKeyPageAndBaseAreRejected():void {
    foreach (
      [
        static fn() => PaginationUrlBuilder::forPage(0),
        static fn() => PaginationUrlBuilder::forPage(1, '/items', 'page[]'),
        static fn() => PaginationUrlBuilder::forPage(1, '/items', 'page', ['filter[]' => 'x']),
        static fn() => PaginationUrlBuilder::forPage(1, '/items', 'page', ['filter' => ['nested']]),
        static fn() => PaginationUrlBuilder::forPage(1, "/items\nheader:value"),
      ] as $operation
    ) {
      try {
        $operation();
        self::fail('Invalid URL configuration was accepted.');
      } catch (InvalidArgumentException) {
        self::addToAssertionCount(1);
      }
    }
  }
}
