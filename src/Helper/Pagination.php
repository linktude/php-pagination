<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper;

use InvalidArgumentException;
use LengthException;

/**
 * Bounded, transport-neutral pagination calculations and metadata.
 *
 * Canonical state is prefixed with $_pagination_ to reduce trait composition
 * collisions. Deprecated aliases keep released 1.x consumers executable.
 */
trait Pagination {

  public const MAX_MATERIALIZED_PAGES = 1000;

  protected int $_pagination_requested_page = PaginationInput::DEFAULT_PAGE;
  protected int $_pagination_current_page = PaginationInput::DEFAULT_PAGE;
  protected int $_pagination_per_page = PaginationInput::DEFAULT_PER_PAGE;
  protected int $_pagination_max_per_page = PaginationInput::DEFAULT_MAX_PER_PAGE;
  protected int $_pagination_total_count = 0;

  /**
   * @deprecated 1.1 compatibility aliases for released consumers. These are
   * synchronized by the public API and must not be written directly.
   */
  protected int $_current_page = PaginationInput::DEFAULT_PAGE;
  protected int $_per_page = PaginationInput::DEFAULT_PER_PAGE;
  protected int $_total_count = 0;

  /** Apply a validated input DTO atomically. */
  public function applyPagination(PaginationInput $input):static {
    $this->_pagination_max_per_page = $input->maxPerPage;
    $this->_pagination_per_page = $input->perPage;
    $this->_pagination_requested_page = $input->page;
    $this->_paginationSyncCurrentPage();
    return $this;
  }

  /**
   * Configure from an explicit input map. Request globals are never consulted.
   *
   * @param array<string, mixed> $values
   */
  public function fromArray(
    array $values,
    string $page_key = 'page',
    string $per_page_key = 'per_page',
    int $default_per_page = PaginationInput::DEFAULT_PER_PAGE,
    int $max_per_page = PaginationInput::DEFAULT_MAX_PER_PAGE
  ):static {
    return $this->applyPagination(PaginationInput::fromArray(
      $values,
      $page_key,
      $per_page_key,
      PaginationInput::DEFAULT_PAGE,
      $default_per_page,
      $max_per_page
    ));
  }

  /** Set and retain the requested 1-based page. */
  public function setPage(int $page):static {
    PaginationInput::assertOffsetSafe($page, $this->_pagination_per_page);
    $this->_pagination_requested_page = $page;
    $this->_paginationSyncCurrentPage();
    return $this;
  }

  /** Set the validated page size within the configured maximum. */
  public function setPerPage(int $per_page):static {
    if ($per_page < 1 || $per_page > $this->_pagination_max_per_page) {
      throw new InvalidArgumentException('Page size must be within the configured maximum.');
    }
    PaginationInput::assertOffsetSafe($this->_pagination_requested_page, $per_page);
    $this->_pagination_per_page = $per_page;
    $this->_paginationSyncCurrentPage();
    return $this;
  }

  /**
   * Configure the maximum page size. Lowering it clamps the existing page size
   * to the new policy before synchronizing page boundaries.
   */
  public function setMaxPerPage(int $max_per_page):static {
    if ($max_per_page < 1) {
      throw new InvalidArgumentException('Maximum page size must be greater than zero.');
    }

    $per_page = \min($this->_pagination_per_page, $max_per_page);
    PaginationInput::assertOffsetSafe($this->_pagination_requested_page, $per_page);
    $this->_pagination_max_per_page = $max_per_page;
    $this->_pagination_per_page = $per_page;
    $this->_paginationSyncCurrentPage();
    return $this;
  }

  /** Set a non-negative total and clamp the effective page if necessary. */
  public function setTotalCount(int $count):static {
    if ($count < 0) {
      throw new InvalidArgumentException('Total item count must not be negative.');
    }
    $this->_pagination_total_count = $count;
    $this->_paginationSyncCurrentPage();
    return $this;
  }

  /** Effective page after applying the current total-count boundary. */
  public function currentPage():int {
    return $this->_pagination_current_page;
  }

  /** Original requested page, retained for redirect/404 policy decisions. */
  public function requestedPage():int {
    return $this->_pagination_requested_page;
  }

  public function wasPageClamped():bool {
    return $this->_pagination_requested_page !== $this->_pagination_current_page;
  }

  public function isRequestedPageValid():bool {
    return $this->isValidPage($this->_pagination_requested_page);
  }

  public function perPage():int {
    return $this->_pagination_per_page;
  }

  /** Direct prepared-query limit value. */
  public function limit():int {
    return $this->_pagination_per_page;
  }

  public function maxPerPage():int {
    return $this->_pagination_max_per_page;
  }

  public function totalCount():int {
    return $this->_pagination_total_count;
  }

  /** Overflow-safe SQL offset for the effective page. */
  public function offset():int {
    PaginationInput::assertOffsetSafe($this->_pagination_current_page, $this->_pagination_per_page);
    return ($this->_pagination_current_page - 1) * $this->_pagination_per_page;
  }

  /** Integer-only total-page calculation. Empty collections have zero pages. */
  public function totalPages():int {
    if ($this->_pagination_total_count === 0) {
      return 0;
    }

    $pages = \intdiv($this->_pagination_total_count, $this->_pagination_per_page);
    return $this->_pagination_total_count % $this->_pagination_per_page === 0
      ? $pages
      : $pages + 1;
  }

  public function previousPage():int {
    return \max(1, $this->_pagination_current_page - 1);
  }

  public function nextPage():int {
    $total = $this->totalPages();
    if ($total === 0) {
      return 1;
    }
    return $this->_pagination_current_page < $total
      ? $this->_pagination_current_page + 1
      : $total;
  }

  public function itemStart():int {
    return $this->_pagination_total_count === 0 ? 0 : $this->offset() + 1;
  }

  public function itemEnd():int {
    if ($this->_pagination_total_count === 0) {
      return 0;
    }

    $offset = $this->offset();
    $remaining = $this->_pagination_total_count - $offset;
    return $offset + \min($this->_pagination_per_page, $remaining);
  }

  /** @return array{0: int, 1: int} */
  public function itemRange():array {
    return [$this->itemStart(), $this->itemEnd()];
  }

  public function isEmpty():bool {
    return $this->_pagination_total_count === 0;
  }

  public function isNotEmpty():bool {
    return !$this->isEmpty();
  }

  public function hasPages():bool {
    return $this->totalPages() > 1;
  }

  public function hasPreviousPage():bool {
    return $this->_pagination_current_page > 1;
  }

  public function hasNextPage():bool {
    return $this->_pagination_current_page < $this->totalPages();
  }

  public function isFirstPage():bool {
    return $this->_pagination_current_page === 1;
  }

  /** Empty collections use virtual page 1, which is both first and last. */
  public function isLastPage():bool {
    $total = $this->totalPages();
    return $total === 0 || $this->_pagination_current_page === $total;
  }

  /** Empty collections accept only their virtual page 1. */
  public function isValidPage(int $page):bool {
    if ($page < 1) {
      return false;
    }
    $total = $this->totalPages();
    return $total === 0 ? $page === 1 : $page <= $total;
  }

  /**
   * Return a bounded UI page window; null represents an ellipsis.
   *
   * @return list<int|null>
   */
  public function pageRange(int $on_each_side = 2):array {
    if ($on_each_side < 0 || $on_each_side > 48) {
      throw new InvalidArgumentException('Page range side must be between 0 and 48.');
    }

    $total = $this->totalPages();
    if ($total <= 1) {
      return $total === 1 ? [1] : [];
    }

    $window_size = ($on_each_side * 2) + 5;
    if ($total <= $window_size) {
      return \range(1, $total);
    }

    $current = $this->_pagination_current_page;
    $pages = [1];
    $left = \max(2, $current - $on_each_side);
    $right_boundary = $total - 1;
    $right = $current >= $right_boundary - $on_each_side
      ? $right_boundary
      : $current + $on_each_side;

    if ($left > 2) {
      $pages[] = null;
    }
    for ($page = $left; $page <= $right; $page++) {
      $pages[] = $page;
    }
    if ($right < $total - 1) {
      $pages[] = null;
    }
    $pages[] = $total;
    return $pages;
  }

  /**
   * Materialize all pages only within an explicit bound.
   *
   * @return list<int>
   */
  public function pages(int $maximum = self::MAX_MATERIALIZED_PAGES):array {
    if ($maximum < 1 || $maximum > self::MAX_MATERIALIZED_PAGES) {
      throw new InvalidArgumentException('Maximum materialized pages must be between 1 and 1000.');
    }

    $total = $this->totalPages();
    if ($total > $maximum) {
      throw new LengthException('Total pages exceed the materialization limit.');
    }
    return $total === 0 ? [] : \range(1, $total);
  }

  /** Compatibility helper for already validated integer values. */
  public function limitClause():string {
    return "LIMIT {$this->_pagination_per_page} OFFSET {$this->offset()}";
  }

  /** @return array{limit: int, offset: int} */
  public function limitOffset():array {
    return ['limit' => $this->_pagination_per_page, 'offset' => $this->offset()];
  }

  /**
   * Build a page URL using an explicit base and allowlisted query map.
   *
   * @param array<string, scalar|null> $query
   */
  public function pageUrl(
    int $page,
    ?string $base_url = null,
    string $page_key = 'page',
    array $query = []
  ):string {
    return PaginationUrlBuilder::forPage($page, $base_url, $page_key, $query);
  }

  /** @param array<string, scalar|null> $query */
  public function previousPageUrl(
    ?string $base_url = null,
    string $page_key = 'page',
    array $query = []
  ):?string {
    return $this->hasPreviousPage()
      ? $this->pageUrl($this->previousPage(), $base_url, $page_key, $query)
      : null;
  }

  /** @param array<string, scalar|null> $query */
  public function nextPageUrl(
    ?string $base_url = null,
    string $page_key = 'page',
    array $query = []
  ):?string {
    return $this->hasNextPage()
      ? $this->pageUrl($this->nextPage(), $base_url, $page_key, $query)
      : null;
  }

  /**
   * @return array{
   *   current_page: int,
   *   requested_page: int,
   *   requested_page_valid: bool,
   *   page_was_clamped: bool,
   *   per_page: int,
   *   total: int,
   *   total_pages: int,
   *   from: int,
   *   to: int,
   *   has_more: bool,
   *   is_first_page: bool,
   *   is_last_page: bool
   * }
   */
  public function paginationToArray():array {
    return $this->_paginationMetadataArray();
  }

  /**
   * Build candidate metadata without dispatching through a consumer override.
   *
   * @return array{
   *   current_page: int,
   *   requested_page: int,
   *   requested_page_valid: bool,
   *   page_was_clamped: bool,
   *   per_page: int,
   *   total: int,
   *   total_pages: int,
   *   from: int,
   *   to: int,
   *   has_more: bool,
   *   is_first_page: bool,
   *   is_last_page: bool
   * }
   */
  private function _paginationMetadataArray():array {
    return [
      'current_page' => $this->_pagination_current_page,
      'requested_page' => $this->_pagination_requested_page,
      'requested_page_valid' => $this->isRequestedPageValid(),
      'page_was_clamped' => $this->wasPageClamped(),
      'per_page' => $this->_pagination_per_page,
      'total' => $this->_pagination_total_count,
      'total_pages' => $this->totalPages(),
      'from' => $this->itemStart(),
      'to' => $this->itemEnd(),
      'has_more' => $this->hasNextPage(),
      'is_first_page' => $this->isFirstPage(),
      'is_last_page' => $this->isLastPage(),
    ];
  }

  /**
   * @param array<string, scalar|null> $query
   * @return array{
   *   current_page: int,
   *   requested_page: int,
   *   requested_page_valid: bool,
   *   page_was_clamped: bool,
   *   per_page: int,
   *   total: int,
   *   total_pages: int,
   *   from: int,
   *   to: int,
   *   has_more: bool,
   *   is_first_page: bool,
   *   is_last_page: bool,
   *   links: array{first: string, last: string|null, prev: string|null, next: string|null}
   * }
   */
  public function paginationMeta(
    ?string $base_url = null,
    string $page_key = 'page',
    array $query = []
  ):array {
    $meta = $this->_paginationMetadataArray();
    $meta['links'] = [
      'first' => $this->pageUrl(1, $base_url, $page_key, $query),
      'last' => $this->totalPages() > 0
        ? $this->pageUrl($this->totalPages(), $base_url, $page_key, $query)
        : null,
      'prev' => $this->previousPageUrl($base_url, $page_key, $query),
      'next' => $this->nextPageUrl($base_url, $page_key, $query),
    ];
    return $meta;
  }

  private function _paginationSyncCurrentPage():void {
    $total = $this->totalPages();
    $this->_pagination_current_page = $total === 0
      ? 1
      : \min($this->_pagination_requested_page, $total);
    $this->_paginationSyncLegacyState();
  }

  private function _paginationSyncLegacyState():void {
    $this->_current_page = $this->_pagination_current_page;
    $this->_per_page = $this->_pagination_per_page;
    $this->_total_count = $this->_pagination_total_count;
  }
}
