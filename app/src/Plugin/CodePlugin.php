<?php

namespace App\Plugin;

/**
 * A code plugin: a Composer package whose Symfony bundle contributes services to Orchestra's extension ports.
 * Extend AbstractCodePlugin rather than implementing this directly.
 */
interface CodePlugin
{
    public function getName(): string;

    public function description(): string;
}
