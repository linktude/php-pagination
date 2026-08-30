<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper\Tests;

use ErrorException;
use OverflowException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use TimeFrontiers\Database\Multiform;
use TimeFrontiers\Database\MultiformQuery;
use TimeFrontiers\Helper\DatabaseObject;
use TimeFrontiers\Helper\Pagination;

final class DatabaseObjectPaginationFixture {

  use DatabaseObject, Pagination;

  protected static string $_db_name = 'test_database';
  protected static string $_table_name = 'test_records';
  protected static string $_primary_key = 'id';
}

final class PaginationCompositionTest extends TestCase {

  public function testPaginationComposesWithReleasedDatabaseObjectTrait():void {
    $subject = (new DatabaseObjectPaginationFixture())
      ->setPerPage(25)
      ->setPage(2)
      ->setTotalCount(60);

    self::assertSame(2, $subject->currentPage());
    self::assertSame(['limit' => 25, 'offset' => 25], $subject->limitOffset());
  }

  public function testPaginationComposesWithReleasedMultiformEntity():void {
    $subject = (new Multiform('test_database', 'test_records'))
      ->setPerPage(10)
      ->setPage(2)
      ->setTotalCount(25);

    self::assertSame([11, 20], $subject->itemRange());
    self::assertSame(3, $subject->totalPages());
  }

  public function testReleasedMultiformQueryPaginationMethodsExecuteStrictly():void {
    $previousHandler = \set_error_handler(
      static function(int $severity, string $message, string $file, int $line):never {
        throw new ErrorException($message, 0, $severity, $file, $line);
      }
    );

    try {
      $subject = $this->multiformQueryWithoutConnection()
        ->setPerPage(25)
        ->setPage(2)
        ->setTotalCount(60);

      self::assertSame('LIMIT 25 OFFSET 25', $subject->limitClause());
      self::assertSame(['limit' => 25, 'offset' => 25], $subject->limitOffset());
      self::assertSame(50, $subject->itemEnd());
      self::assertSame(
        [
          'current_page' => 2,
          'per_page' => 25,
          'total' => 60,
          'total_pages' => 3,
          'from' => 26,
          'to' => 50,
          'has_more' => true,
          'is_first_page' => false,
          'is_last_page' => false,
        ],
        $subject->paginationToArray()
      );

      $meta = $subject->paginationMeta('/records');
      self::assertSame(2, $meta['current_page']);
      self::assertSame(2, $meta['requested_page']);
      self::assertTrue($meta['requested_page_valid']);
      self::assertFalse($meta['page_was_clamped']);
      self::assertSame('/records?page=1', $meta['links']['prev']);
      self::assertSame('/records?page=3', $meta['links']['next']);
    } finally {
      \restore_error_handler();
      unset($previousHandler);
    }
  }

  public function testReleasedMultiformQueryRejectsTheAuditedOverflowBoundary():void {
    $safePage = \intdiv(\PHP_INT_MAX - 2, 2) + 1;
    $subject = $this->multiformQueryWithoutConnection()
      ->setPerPage(2)
      ->setPage($safePage)
      ->setTotalCount(\PHP_INT_MAX);

    self::assertSame(\PHP_INT_MAX - 3, $subject->paginationOffset());
    self::assertSame(\PHP_INT_MAX - 1, $subject->itemEnd());

    $auditedOverflowPage = \intdiv(\PHP_INT_MAX - 1, 2) + 1;
    $this->expectException(OverflowException::class);
    $subject->setPage($auditedOverflowPage);
  }

  private function multiformQueryWithoutConnection():MultiformQuery {
    $reflection = new ReflectionClass(MultiformQuery::class);
    /** @var MultiformQuery $subject */
    $subject = $reflection->newInstanceWithoutConstructor();
    return $subject;
  }
}
