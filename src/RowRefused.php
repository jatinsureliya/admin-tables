<?php

namespace Shree\AdminTables;

use RuntimeException;

/** Thrown by refuse() in a bulk action: this row may not change, and the message says why. */
final class RowRefused extends RuntimeException {}
