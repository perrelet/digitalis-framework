<?php

declare(strict_types=1);

namespace Lattice;

// An Error, not an Exception: plugins catch Exception around their own writes.
class Credential_Stop extends \Error {}
