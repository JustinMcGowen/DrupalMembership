<?php

namespace Drupal\membership\Service;

class PriceRoleMappingParser {

  /**
   * Parse the price-to-role mapping from a string.
   *
   * Example input:
   * ```
   * price_abc|member
   * price_xyz|premium,subscriber
   * ```
   *
   * @param string $input
   * @return array
   *   ['price_abc' => ['member'], 'price_xyz' => ['premium', 'subscriber']]
   */
  public function parse(string $input): array {
    $mapping = [];

    foreach (explode("\n", $input) as $line) {
      $line = trim($line);
      if ($line && strpos($line, '|') !== FALSE) {
        [$price_id, $roles] = array_map('trim', explode('|', $line, 2));
        $mapping[$price_id] = array_map('trim', explode(',', $roles));
      }
    }

    return $mapping;
  }
}