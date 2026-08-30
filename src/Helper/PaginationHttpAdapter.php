<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper;

/**
 * Optional HTTP edge adapter. The core Pagination trait never reads globals.
 */
final class PaginationHttpAdapter {

  /**
   * @param array<string, mixed> $query
   */
  public static function fromQuery(
    array $query,
    string $pageKey = 'page',
    string $perPageKey = 'per_page',
    int $defaultPage = PaginationInput::DEFAULT_PAGE,
    int $defaultPerPage = PaginationInput::DEFAULT_PER_PAGE,
    int $maxPerPage = PaginationInput::DEFAULT_MAX_PER_PAGE
  ):PaginationInput {
    return PaginationInput::fromArray(
      $query,
      $pageKey,
      $perPageKey,
      $defaultPage,
      $defaultPerPage,
      $maxPerPage
    );
  }

  /**
   * Read URL query parameters only. POST data is deliberately never consulted.
   */
  public static function fromGlobals(
    string $pageKey = 'page',
    string $perPageKey = 'per_page',
    int $defaultPage = PaginationInput::DEFAULT_PAGE,
    int $defaultPerPage = PaginationInput::DEFAULT_PER_PAGE,
    int $maxPerPage = PaginationInput::DEFAULT_MAX_PER_PAGE
  ):PaginationInput {
    $query = [];
    foreach ($_GET as $key => $value) {
      if (\is_string($key)) {
        $query[$key] = $value;
      }
    }

    return self::fromQuery(
      $query,
      $pageKey,
      $perPageKey,
      $defaultPage,
      $defaultPerPage,
      $maxPerPage
    );
  }
}
