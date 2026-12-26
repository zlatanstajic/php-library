<?php

/**
 * Image access policy
 *
 * @author       Zlatan Stajić <contact@zlatanstajic.com>
 */

namespace PHP_Library\Core\Files;

/**
 * Controls whether image helpers may read URI-scheme locations
 */
enum Image_Access_Policy
{
    case TRUSTED;
    case LOCAL_ONLY;
}
