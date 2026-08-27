<?php

declare(strict_types=1);

namespace App\Repositories;

final class TaxRepository extends BaseRepository
{
    protected string $table = 'tax_rules';

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->select('SELECT * FROM tax_rules ORDER BY priority, name');
    }

    /**
     * Rules that apply to a billing address, most specific first.
     *
     * A rule with NULL country/state is a catch-all; a state rule only applies
     * when the state matches case-insensitively.
     *
     * @return list<array<string,mixed>>
     */
    public function applicable(?string $country, ?string $state): array
    {
        return $this->db->select(
            'SELECT * FROM tax_rules
             WHERE status = "active"
               AND (country IS NULL OR country = "" OR country = ?)
               AND (state IS NULL OR state = "" OR LOWER(state) = LOWER(?))
             ORDER BY priority ASC, id ASC',
            [strtoupper((string) $country), (string) $state]
        );
    }
}
