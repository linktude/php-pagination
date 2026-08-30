<?php

declare(strict_types=1);

namespace TimeFrontiers\Helper\Tests;

use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;
use TimeFrontiers\Helper\PaginationHttpAdapter;
use TimeFrontiers\Helper\PaginationInput;

final class PaginationInputTest extends TestCase {

  public function testFromArrayNormalizesCanonicalIntegerStrings():void {
    $input = PaginationInput::fromArray(['page' => '12', 'per_page' => '50']);

    self::assertSame(12, $input->page);
    self::assertSame(50, $input->perPage);
    self::assertSame(1000, $input->maxPerPage);
  }

  public function testFromArrayUsesExplicitDefaultsAndCustomKeys():void {
    $input = PaginationInput::fromArray([], 'p', 'size', 3, 15, 30);

    self::assertSame(3, $input->page);
    self::assertSame(15, $input->perPage);
    self::assertSame(30, $input->maxPerPage);
  }

  public function testMalformedPageAndPageSizeInputsAreRejected():void {
    $invalid = [0, -1, '0', '-1', '1.0', '1e2', '01', '+1', ' 1 ', '', true, false, null, [], '999999999999999999999999999999999'];

    foreach ($invalid as $value) {
      foreach (['page', 'per_page'] as $key) {
        try {
          PaginationInput::fromArray([$key => $value]);
          self::fail('Malformed pagination input was accepted.');
        } catch (InvalidArgumentException|OverflowException) {
          self::addToAssertionCount(1);
        }
      }
    }
  }

  public function testMaximumPageSizeAndParameterNamesAreValidated():void {
    foreach (
      [
        static fn() => PaginationInput::fromValues(1, 101, 100),
        static fn() => PaginationInput::fromValues(1, 1, 0),
        static fn() => PaginationInput::fromArray([], '1page'),
        static fn() => PaginationInput::fromArray([], 'page[]'),
        static fn() => PaginationInput::fromArray([], 'page', 'page'),
      ] as $operation
    ) {
      try {
        $operation();
        self::fail('Invalid pagination configuration was accepted.');
      } catch (InvalidArgumentException) {
        self::addToAssertionCount(1);
      }
    }
  }

  public function testOffsetOverflowIsRejectedBeforeArithmetic():void {
    $this->expectException(OverflowException::class);
    PaginationInput::fromValues(\PHP_INT_MAX, 2);
  }

  public function testHttpAdapterReadsGetOnlyAndNeverFallsBackToPost():void {
    $previousGet = $_GET;
    $previousPost = $_POST;

    try {
      $_GET = ['page' => '4'];
      $_POST = ['page' => '99', 'per_page' => '500'];

      $input = PaginationHttpAdapter::fromGlobals(defaultPerPage: 25, maxPerPage: 100);
      self::assertSame(4, $input->page);
      self::assertSame(25, $input->perPage);
    } finally {
      $_GET = $previousGet;
      $_POST = $previousPost;
    }
  }

  public function testTraitFromArrayNeverReadsRequestGlobals():void {
    $previousGet = $_GET;
    $previousPost = $_POST;

    try {
      $_GET = ['page' => '77', 'per_page' => '900'];
      $_POST = ['page' => '88', 'per_page' => '800'];

      $subject = new PaginationHarness();
      $subject->fromArray([], default_per_page: 30, max_per_page: 50);
      self::assertSame(1, $subject->requestedPage());
      self::assertSame(30, $subject->perPage());
    } finally {
      $_GET = $previousGet;
      $_POST = $previousPost;
    }
  }
}
