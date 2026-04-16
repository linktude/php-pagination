<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper;

/**
 * Pagination trait for database objects and collections.
 *
 * Provides pagination calculations and metadata for query results.
 * Designed to work with DatabaseObject and Multiform traits.
 *
 * @example
 * ```php
 * class User {
 *   use DatabaseObject, Pagination;
 * }
 *
 * $users = User::findAll();
 * $users->setPage(2)->setPerPage(25);
 *
 * // In query
 * $sql = "SELECT * FROM users LIMIT {$this->perPage()} OFFSET {$this->offset()}";
 *
 * // For UI
 * echo "Showing {$this->itemStart()}-{$this->itemEnd()} of {$this->totalCount()}";
 * ```
 */
trait Pagination {

  protected int $_current_page = 1;
  protected int $_per_page = 20;
  protected int $_total_count = 0;

  // =========================================================================
  // Setters
  // =========================================================================

  /**
   * Set the current page number.
   *
   * @param int $page Page number (1-indexed).
   * @return static
   */
  public function setPage(int $page):static {
    $this->_current_page = \max(1, $page);
    return $this;
  }

  /**
   * Set items per page.
   *
   * @param int $per_page Items per page (min: 1, max: 1000).
   * @return static
   */
  public function setPerPage(int $per_page):static {
    $this->_per_page = \max(1, \min(1000, $per_page));
    return $this;
  }

  /**
   * Set total item count.
   *
   * @param int $count Total number of items.
   * @return static
   */
  public function setTotalCount(int $count):static {
    $this->_total_count = \max(0, $count);
    return $this;
  }

  /**
   * Configure pagination from request parameters.
   *
   * @param string $page_key Query parameter for page (default: 'page').
   * @param string $per_page_key Query parameter for per_page (default: 'per_page').
   * @param int $default_per_page Default items per page.
   * @return static
   */
  public function fromRequest(
    string $page_key = 'page',
    string $per_page_key = 'per_page',
    int $default_per_page = 20
  ):static {
    $page = (int)($_GET[$page_key] ?? $_POST[$page_key] ?? 1);
    $per_page = (int)($_GET[$per_page_key] ?? $_POST[$per_page_key] ?? $default_per_page);

    $this->setPage($page);
    $this->setPerPage($per_page);

    return $this;
  }

  // =========================================================================
  // Getters
  // =========================================================================

  /**
   * Get current page number.
   */
  public function currentPage():int {
    return $this->_current_page;
  }

  /**
   * Get items per page.
   */
  public function perPage():int {
    return $this->_per_page;
  }

  /**
   * Get total item count.
   */
  public function totalCount():int {
    return $this->_total_count;
  }

  // =========================================================================
  // Calculations
  // =========================================================================

  /**
   * Get SQL OFFSET value.
   */
  public function offset():int {
    return ($this->_current_page - 1) * $this->_per_page;
  }

  /**
   * Get total number of pages.
   */
  public function totalPages():int {
    if ($this->_per_page <= 0) {
      return 0;
    }
    return (int)\ceil($this->_total_count / $this->_per_page);
  }

  /**
   * Get previous page number.
   */
  public function previousPage():int {
    return \max(1, $this->_current_page - 1);
  }

  /**
   * Get next page number.
   */
  public function nextPage():int {
    return \min($this->totalPages(), $this->_current_page + 1);
  }

  /**
   * Get first item number on current page (1-indexed).
   */
  public function itemStart():int {
    if ($this->_total_count === 0) {
      return 0;
    }
    return $this->offset() + 1;
  }

  /**
   * Get last item number on current page.
   */
  public function itemEnd():int {
    if ($this->_total_count === 0) {
      return 0;
    }
    return \min($this->_total_count, $this->offset() + $this->_per_page);
  }

  /**
   * Get item range as array [start, end].
   *
   * @return array{0: int, 1: int}
   */
  public function itemRange():array {
    return [$this->itemStart(), $this->itemEnd()];
  }

  // =========================================================================
  // State Checks
  // =========================================================================

  /**
   * Check if there are any results.
   */
  public function isEmpty():bool {
    return $this->_total_count === 0;
  }

  /**
   * Check if there are results.
   */
  public function isNotEmpty():bool {
    return $this->_total_count > 0;
  }

  /**
   * Check if there are multiple pages.
   */
  public function hasPages():bool {
    return $this->totalPages() > 1;
  }

  /**
   * Check if a previous page exists.
   */
  public function hasPreviousPage():bool {
    return $this->_current_page > 1;
  }

  /**
   * Check if a next page exists.
   */
  public function hasNextPage():bool {
    return $this->_current_page < $this->totalPages();
  }

  /**
   * Check if on the first page.
   */
  public function isFirstPage():bool {
    return $this->_current_page === 1;
  }

  /**
   * Check if on the last page.
   */
  public function isLastPage():bool {
    return $this->_current_page >= $this->totalPages();
  }

  /**
   * Check if page number is valid.
   */
  public function isValidPage(int $page):bool {
    return $page >= 1 && $page <= $this->totalPages();
  }

  // =========================================================================
  // Page Range for UI
  // =========================================================================

  /**
   * Get array of page numbers for pagination UI.
   *
   * Returns page numbers with null for ellipsis gaps.
   *
   * @param int $on_each_side Pages to show on each side of current.
   * @return array<int|null> Page numbers, null represents ellipsis.
   *
   * @example
   * ```php
   * // Current page 5, total 10 pages, on_each_side=2
   * $pages = $this->pageRange(2);
   * // [1, null, 3, 4, 5, 6, 7, null, 10]
   * ```
   */
  public function pageRange(int $on_each_side = 2):array {
    $total = $this->totalPages();

    if ($total <= 1) {
      return $total === 1 ? [1] : [];
    }

    // If total pages is small, show all
    $window_size = ($on_each_side * 2) + 5; // sides + current + first + last + 2 ellipsis
    if ($total <= $window_size) {
      return \range(1, $total);
    }

    $current = $this->_current_page;
    $pages = [];

    // Always include first page
    $pages[] = 1;

    // Left side
    $left_start = \max(2, $current - $on_each_side);
    if ($left_start > 2) {
      $pages[] = null; // Ellipsis
    }

    // Middle range
    $left = \max(2, $current - $on_each_side);
    $right = \min($total - 1, $current + $on_each_side);

    for ($i = $left; $i <= $right; $i++) {
      $pages[] = $i;
    }

    // Right side
    if ($right < $total - 1) {
      $pages[] = null; // Ellipsis
    }

    // Always include last page
    if ($total > 1) {
      $pages[] = $total;
    }

    return $pages;
  }

  /**
   * Get simple array of all page numbers.
   *
   * @return array<int>
   */
  public function pages():array {
    $total = $this->totalPages();
    return $total > 0 ? \range(1, $total) : [];
  }

  // =========================================================================
  // SQL Helpers
  // =========================================================================

  /**
   * Get LIMIT clause for SQL.
   *
   * @return string "LIMIT X OFFSET Y"
   */
  public function limitClause():string {
    return "LIMIT {$this->_per_page} OFFSET {$this->offset()}";
  }

  /**
   * Get LIMIT and OFFSET as array.
   *
   * @return array{limit: int, offset: int}
   */
  public function limitOffset():array {
    return [
      'limit'  => $this->_per_page,
      'offset' => $this->offset(),
    ];
  }

  // =========================================================================
  // URL Helpers
  // =========================================================================

  /**
   * Build URL for a specific page.
   *
   * @param int $page Target page number.
   * @param string|null $base_url Base URL (default: current URL).
   * @param string $page_key Query parameter name for page.
   * @return string
   */
  public function pageUrl(
    int $page,
    ?string $base_url = null,
    string $page_key = 'page'
  ):string {
    if ($base_url === null) {
      $base_url = \strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';
    }

    $params = $_GET;
    $params[$page_key] = $page;

    $query = \http_build_query($params);
    return $base_url . ($query ? '?' . $query : '');
  }

  /**
   * Get URL for previous page.
   */
  public function previousPageUrl(?string $base_url = null, string $page_key = 'page'):?string {
    if (!$this->hasPreviousPage()) {
      return null;
    }
    return $this->pageUrl($this->previousPage(), $base_url, $page_key);
  }

  /**
   * Get URL for next page.
   */
  public function nextPageUrl(?string $base_url = null, string $page_key = 'page'):?string {
    if (!$this->hasNextPage()) {
      return null;
    }
    return $this->pageUrl($this->nextPage(), $base_url, $page_key);
  }

  // =========================================================================
  // Export
  // =========================================================================

  /**
   * Get pagination metadata as array.
   *
   * Useful for API responses.
   *
   * @return array
   */
  public function paginationToArray():array {
    return [
      'current_page'   => $this->_current_page,
      'per_page'       => $this->_per_page,
      'total'          => $this->_total_count,
      'total_pages'    => $this->totalPages(),
      'from'           => $this->itemStart(),
      'to'             => $this->itemEnd(),
      'has_more'       => $this->hasNextPage(),
      'is_first_page'  => $this->isFirstPage(),
      'is_last_page'   => $this->isLastPage(),
    ];
  }

  /**
   * Get pagination metadata for API response (links included).
   *
   * @param string|null $base_url Base URL for links.
   * @param string $page_key Query parameter name for page.
   * @return array
   */
  public function paginationMeta(?string $base_url = null, string $page_key = 'page'):array {
    $meta = $this->paginationToArray();

    $meta['links'] = [
      'first' => $this->pageUrl(1, $base_url, $page_key),
      'last'  => $this->totalPages() > 0 ? $this->pageUrl($this->totalPages(), $base_url, $page_key) : null,
      'prev'  => $this->previousPageUrl($base_url, $page_key),
      'next'  => $this->nextPageUrl($base_url, $page_key),
    ];

    return $meta;
  }
}
