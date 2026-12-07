<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Categories\Exceptions;

use RuntimeException;

/**
 * A change would break the category tree: a parent that does not exist or is
 * of another type, a category moved under itself or one of its descendants,
 * the delete of a category with children while children_on_delete is
 * "restrict", or a reorder of categories that are not siblings. Nothing is
 * changed. The message is translated (namespace "categories").
 */
final class CategoryTreeException extends RuntimeException
{
}
