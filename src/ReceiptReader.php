<?php

namespace Keepslip;

/** Swap the AI provider by writing another one of these. */
interface ReceiptReader
{
    /**
     * @param  array<string, string>  $images  id => file path
     * @return array<string, array{raw: ?array<string, mixed>, cost: float, seconds: float, error: ?string, final?: bool}> final: trying again is no use
     */
    public function read(array $images): array;
}
