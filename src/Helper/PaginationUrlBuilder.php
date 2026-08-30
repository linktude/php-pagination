<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper;

use InvalidArgumentException;

/**
 * Presentation adapter for building page links from explicit query state.
 */
final class PaginationUrlBuilder {

  /**
   * @param array<string, mixed> $query
   */
  public static function forPage(
    int $page,
    ?string $baseUrl = null,
    string $pageKey = 'page',
    array $query = []
  ):string {
    if ($page < 1) {
      throw new InvalidArgumentException('Link page must be greater than zero.');
    }
    PaginationInput::assertParameterName($pageKey);

    $baseUrl ??= '';
    if (\preg_match('/[\x00-\x1F\x7F]/', $baseUrl)) {
      throw new InvalidArgumentException('Pagination base URL contains control characters.');
    }

    $hasFragment = \str_contains($baseUrl, '#');
    [$withoutFragment, $fragment] = self::splitOnce($baseUrl, '#');
    [$path, $baseQueryString] = self::splitOnce($withoutFragment, '?');

    $baseQuery = [];
    if ($baseQueryString !== '') {
      \parse_str($baseQueryString, $baseQuery);
    }

    foreach ($query as $key => $value) {
      PaginationInput::assertParameterName($key);
      if (!\is_scalar($value) && $value !== null) {
        throw new InvalidArgumentException('Pagination query values must be scalar or null.');
      }
      $baseQuery[$key] = $value;
    }
    $baseQuery[$pageKey] = $page;

    $encoded = \http_build_query($baseQuery, '', '&', \PHP_QUERY_RFC3986);
    $url = $path . ($encoded !== '' ? '?' . $encoded : '');
    return $hasFragment ? $url . '#' . $fragment : $url;
  }

  /** @return array{0: string, 1: string} */
  private static function splitOnce(string $value, string $separator):array {
    $position = \strpos($value, $separator);
    if ($position === false) {
      return [$value, ''];
    }

    return [\substr($value, 0, $position), \substr($value, $position + 1)];
  }
}
