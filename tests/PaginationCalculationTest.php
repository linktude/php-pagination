<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper\Tests;

use InvalidArgumentException;
use LengthException;
use OverflowException;
use PHPUnit\Framework\TestCase;

final class PaginationCalculationTest extends TestCase {

  public function testEmptyCollectionHasConsistentVirtualPageOne():void {
    $subject = new PaginationHarness();

    self::assertSame(1, $subject->currentPage());
    self::assertSame(1, $subject->requestedPage());
    self::assertSame(0, $subject->totalPages());
    self::assertSame(0, $subject->offset());
    self::assertSame([0, 0], $subject->itemRange());
    self::assertSame(1, $subject->previousPage());
    self::assertSame(1, $subject->nextPage());
    self::assertTrue($subject->isFirstPage());
    self::assertTrue($subject->isLastPage());
    self::assertTrue($subject->isValidPage(1));
    self::assertFalse($subject->isValidPage(2));
    self::assertFalse($subject->hasPreviousPage());
    self::assertFalse($subject->hasNextPage());
  }

  public function testNormalPageCalculationsAndPreparedValuesRemainCompatible():void {
    $subject = (new PaginationHarness())
      ->setPerPage(20)
      ->setPage(3)
      ->setTotalCount(95);

    self::assertSame(3, $subject->currentPage());
    self::assertSame(5, $subject->totalPages());
    self::assertSame(40, $subject->offset());
    self::assertSame(20, $subject->limit());
    self::assertSame([41, 60], $subject->itemRange());
    self::assertSame(['limit' => 20, 'offset' => 40], $subject->limitOffset());
    self::assertSame('LIMIT 20 OFFSET 40', $subject->limitClause());
    self::assertTrue($subject->hasPreviousPage());
    self::assertTrue($subject->hasNextPage());
    self::assertSame(2, $subject->previousPage());
    self::assertSame(4, $subject->nextPage());
  }

  public function testOutOfRangeRequestIsRetainedAndEffectivePageIsClamped():void {
    $subject = (new PaginationHarness())
      ->setPerPage(20)
      ->setPage(10)
      ->setTotalCount(95);

    self::assertSame(10, $subject->requestedPage());
    self::assertSame(5, $subject->currentPage());
    self::assertTrue($subject->wasPageClamped());
    self::assertFalse($subject->isRequestedPageValid());
    self::assertSame([81, 95], $subject->itemRange());
    self::assertFalse($subject->hasNextPage());
    self::assertTrue($subject->isLastPage());

    $meta = $subject->paginationToArray();
    self::assertSame(10, $meta['requested_page']);
    self::assertSame(5, $meta['current_page']);
    self::assertTrue($meta['page_was_clamped']);
    self::assertFalse($meta['requested_page_valid']);
  }

  public function testSettingTotalsResynchronizesPreviouslyRequestedPage():void {
    $subject = (new PaginationHarness())->setPage(4);
    self::assertSame(1, $subject->currentPage());
    self::assertTrue($subject->wasPageClamped());

    $subject->setTotalCount(100);
    self::assertSame(4, $subject->currentPage());
    self::assertFalse($subject->wasPageClamped());

    $subject->setTotalCount(10);
    self::assertSame(1, $subject->currentPage());
    self::assertTrue($subject->wasPageClamped());
  }

  public function testNegativeAndZeroSetterValuesAreRejected():void {
    $subject = new PaginationHarness();

    foreach (
      [
        static fn() => $subject->setPage(0),
        static fn() => $subject->setPerPage(0),
        static fn() => $subject->setMaxPerPage(0),
        static fn() => $subject->setTotalCount(-1),
      ] as $operation
    ) {
      try {
        $operation();
        self::fail('Invalid pagination value was accepted.');
      } catch (InvalidArgumentException) {
        self::addToAssertionCount(1);
      }
    }
  }

  public function testConfigurableMaximumCanLowerPageSizePolicy():void {
    $subject = (new PaginationHarness())->setMaxPerPage(10);

    self::assertSame(10, $subject->maxPerPage());
    self::assertSame(10, $subject->perPage());

    $this->expectException(InvalidArgumentException::class);
    $subject->setPerPage(11);
  }

  public function testIntegerBoundaryCalculationsDoNotOverflow():void {
    $subject = (new PaginationHarness())
      ->setPerPage(1)
      ->setPage(\PHP_INT_MAX)
      ->setTotalCount(\PHP_INT_MAX);

    self::assertSame(\PHP_INT_MAX, $subject->totalPages());
    self::assertSame(\PHP_INT_MAX - 1, $subject->offset());
    self::assertSame([\PHP_INT_MAX, \PHP_INT_MAX], $subject->itemRange());
    self::assertSame(\PHP_INT_MAX, $subject->nextPage());
    self::assertSame(
      [1, null, \PHP_INT_MAX - 2, \PHP_INT_MAX - 1, \PHP_INT_MAX],
      $subject->pageRange(2)
    );
  }

  public function testSetterRejectsOffsetOverflow():void {
    $subject = (new PaginationHarness())->setPerPage(2);

    $this->expectException(OverflowException::class);
    $subject->setPage(\PHP_INT_MAX);
  }

  public function testPageRangeIsBoundedAndRejectsInvalidRadius():void {
    $subject = (new PaginationHarness())
      ->setPerPage(1)
      ->setPage(5000)
      ->setTotalCount(10000);

    self::assertSame([1, null, 4998, 4999, 5000, 5001, 5002, null, 10000], $subject->pageRange(2));
    self::assertLessThanOrEqual(101, \count($subject->pageRange(48)));

    foreach ([-1, 49] as $radius) {
      try {
        $subject->pageRange($radius);
        self::fail('Invalid page radius was accepted.');
      } catch (InvalidArgumentException) {
        self::addToAssertionCount(1);
      }
    }
  }

  public function testPagesMaterializationRequiresAnExplicitSafeBound():void {
    $subject = (new PaginationHarness())->setPerPage(1)->setTotalCount(1001);

    try {
      $subject->pages();
      self::fail('An oversized page range was materialized.');
    } catch (LengthException) {
      self::addToAssertionCount(1);
    }

    $subject->setTotalCount(20);
    self::assertCount(20, $subject->pages(20));

    foreach ([0, PaginationHarness::MAX_MATERIALIZED_PAGES + 1, \PHP_INT_MAX] as $maximum) {
      try {
        $subject->pages($maximum);
        self::fail('An unsafe materialization maximum was accepted.');
      } catch (InvalidArgumentException) {
        self::addToAssertionCount(1);
      }
    }
  }
}
