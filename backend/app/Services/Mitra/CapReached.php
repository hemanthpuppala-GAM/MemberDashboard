<?php

namespace App\Services\Mitra;

use RuntimeException;

/** Today's model budget (MITRA_DAILY_CAP) is spent; the asker can still send the question to the team. */
class CapReached extends RuntimeException {}
