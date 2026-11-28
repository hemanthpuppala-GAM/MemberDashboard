<?php

namespace App\Services\Mitra\Llm;

use RuntimeException;

/** The model couldn't be reached or answered (rate limit, outage, refusal): the asker is told to try again. */
class LlmUnavailable extends RuntimeException {}
