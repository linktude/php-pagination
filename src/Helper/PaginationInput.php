<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper;

use InvalidArgumentException;
use OverflowException;

/**
 * Strict, transport-neutral pagination input.
 */
final readonly class PaginationInput {

  public const DEFAULT_PAGE = 1;
  public const DEFAULT_PER_PAGE = 20;
  public const DEFAULT_MAX_PER_PAGE = 1000;

  private function __construct(
    public int $page,
    public int $perPage,
    public int $maxPerPage
  ) {}

  /**
   * @param array<string, mixed> $values
   */
  public static function fromArray(
    array $values,
    string $pageKey = 'page',
    string $perPageKey = 'per_page',
    int $defaultPage = self::DEFAULT_PAGE,
    int $defaultPerPage = self::DEFAULT_PER_PAGE,
    int $maxPerPage = self::DEFAULT_MAX_PER_PAGE
  ):self {
    self::assertParameterName($pageKey);
    self::assertParameterName($perPageKey);
    if ($pageKey === $perPageKey) {
      throw new InvalidArgumentException('Page and page-size parameter names must differ.');
    }

    $page = \array_key_exists($pageKey, $values)
      ? self::normalizePositiveInteger($values[$pageKey], 'page')
      : $defaultPage;
    $perPage = \array_key_exists($perPageKey, $values)
      ? self::normalizePositiveInteger($values[$perPageKey], 'page size')
      : $defaultPerPage;

    return self::fromValues($page, $perPage, $maxPerPage);
  }

  public static function fromValues(
    int $page = self::DEFAULT_PAGE,
    int $perPage = self::DEFAULT_PER_PAGE,
    int $maxPerPage = self::DEFAULT_MAX_PER_PAGE
  ):self {
    if ($page < 1) {
      throw new InvalidArgumentException('Page must be greater than zero.');
    }
    if ($maxPerPage < 1) {
      throw new InvalidArgumentException('Maximum page size must be greater than zero.');
    }
    if ($perPage < 1 || $perPage > $maxPerPage) {
      throw new InvalidArgumentException('Page size must be within the configured maximum.');
    }

    self::assertOffsetSafe($page, $perPage);
    return new self($page, $perPage, $maxPerPage);
  }

  public static function assertParameterName(string $name):void {
    if (!\preg_match('/\A[A-Za-z][A-Za-z0-9_.-]{0,63}\z/D', $name)) {
      throw new InvalidArgumentException('Pagination parameter name is invalid.');
    }
  }

  /** Ensure both the page offset and full page window fit in an integer. */
  public static function assertOffsetSafe(int $page, int $perPage):void {
    if ($page < 1 || $perPage < 1) {
      throw new InvalidArgumentException('Page and page size must be greater than zero.');
    }

    $pageIndex = $page - 1;
    if ($pageIndex > \intdiv(\PHP_INT_MAX - $perPage, $perPage)) {
      throw new OverflowException('Pagination page window exceeds the integer range.');
    }
  }

  private static function normalizePositiveInteger(mixed $value, string $field):int {
    if (\is_int($value)) {
      $normalized = $value;
    } elseif (\is_string($value) && \preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $value)) {
      $filtered = \filter_var($value, \FILTER_VALIDATE_INT);
      if (!\is_int($filtered)) {
        throw new OverflowException("Pagination {$field} exceeds the integer range.");
      }
      $normalized = $filtered;
    } else {
      throw new InvalidArgumentException("Pagination {$field} must be a canonical positive integer.");
    }

    if ($normalized < 1) {
      throw new InvalidArgumentException("Pagination {$field} must be greater than zero.");
    }
    return $normalized;
  }
}
