<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

final class AppendOnlyAuditBuilder extends Builder
{
    public function update(array $values): never
    {
        $this->rejectMutation();
    }

    public function delete(): never
    {
        $this->rejectMutation();
    }

    public function forceDelete(): never
    {
        $this->rejectMutation();
    }

    public function upsert(array $values, mixed $uniqueBy, mixed $update = null): never
    {
        $this->rejectMutation();
    }

    public function touch(mixed $column = null): never
    {
        $this->rejectMutation();
    }

    public function increment(mixed $column, mixed $amount = 1, array $extra = []): never
    {
        $this->rejectMutation();
    }

    public function decrement(mixed $column, mixed $amount = 1, array $extra = []): never
    {
        $this->rejectMutation();
    }

    public function incrementEach(array $columns, array $extra = []): never
    {
        $this->rejectMutation();
    }

    public function decrementEach(array $columns, array $extra = []): never
    {
        $this->rejectMutation();
    }

    public function truncate(): never
    {
        $this->rejectMutation();
    }

    private function rejectMutation(): never
    {
        throw new LogicException('Audit records are immutable.');
    }
}
