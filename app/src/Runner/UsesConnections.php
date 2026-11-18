<?php

namespace App\Runner;

use App\Entity\Connection;

/**
 * A harness whose agents pick a Connection (stored as the `connection` agent setting). Connections can be created for every
 * harness that implements this, and only agents on that harness can pick them (see Connection::$harness).
 *
 * The Symfony AI harness uses the connection's endpoint settings; a local harness passes the connection's resolved
 * variables (EnvResolver::resolveAll() on Connection::variableMap()) to its process environment.
 */
interface UsesConnections extends AgentRunner
{
    /** Shown on the connection form: what a connection means for this harness. */
    public function connectionHelp(): string;
}
