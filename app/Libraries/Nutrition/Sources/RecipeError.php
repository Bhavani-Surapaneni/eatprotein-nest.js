<?php

namespace App\Libraries\Nutrition\Sources;

/** An ingredient list that cannot be turned into shares; the message is shown to the admin. */
class RecipeError extends \RuntimeException
{
}
