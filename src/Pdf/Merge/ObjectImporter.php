<?php

declare(strict_types=1);

namespace Dskripchenko\PhpPdf\Pdf\Merge;

use Dskripchenko\PhpPdf\Pdf\Reader\PdfDictionary;
use Dskripchenko\PhpPdf\Pdf\Reader\PdfNull;
use Dskripchenko\PhpPdf\Pdf\Reader\PdfReference;
use Dskripchenko\PhpPdf\Pdf\Reader\PdfStream;
use Dskripchenko\PhpPdf\Pdf\Reader\ReaderDocument;

/**
 * Copies object subtrees from one or more source documents into a single flat
 * object set, assigning fresh sequential IDs and rewriting every indirect
 * reference to its new ID.
 *
 * Streams are copied verbatim (their still-encoded body is preserved); the
 * serializer restates `/Length` from the actual byte count, which also
 * corrects streams whose source was encrypted (AES padding changes the size).
 *
 * A per-source dedup map preserves object sharing and breaks reference cycles:
 * a new ID is reserved *before* the object's contents are imported, so a cycle
 * back to it resolves to that reserved ID. Each source keeps its own map for
 * the importer's lifetime, so switching sources and back does not copy shared
 * objects (fonts, images) again.
 */
final class ObjectImporter
{
    /** @var array<int,mixed> newId → rewritten value */
    private array $objects = [];

    private int $nextId = 1;

    /** @var array<int,int> source object number → newId, for the current source */
    private array $sourceMap = [];

    private ?ReaderDocument $source = null;

    /**
     * Saved dedup maps of inactive sources, keyed by spl_object_id(). A source
     * with a non-empty map is kept alive by $origins, so its id is not reused.
     *
     * @var array<int, array<int,int>>
     */
    private array $sourceMaps = [];

    /** @var array<int, array{ReaderDocument, int}> newId → the source object it was imported from */
    private array $origins = [];

    /** @var array<int, true> newIds written after import (set / allocate) */
    private array $changed = [];

    /**
     * Switch the active source. Object-number dedup is scoped per source, since
     * numbers collide across documents; returning to a source resumes its map.
     */
    public function useSource(ReaderDocument $source): void
    {
        $this->switchTo($source);
    }

    /**
     * Run `$import` against another source, then restore the current one with
     * its dedup map intact — for pulling a few foreign objects (an embedded
     * font, say) into a graph that is still being edited.
     *
     * @template T
     * @param callable(self):T $import
     * @return T
     */
    public function withSource(ReaderDocument $source, callable $import): mixed
    {
        $savedSource = $this->source;
        $this->switchTo($source);
        try {
            return $import($this);
        } finally {
            $this->switchTo($savedSource);
        }
    }

    private function switchTo(?ReaderDocument $source): void
    {
        if ($this->source !== null) {
            $this->sourceMaps[spl_object_id($this->source)] = $this->sourceMap;
        }
        $this->source = $source;
        $this->sourceMap = $source !== null ? ($this->sourceMaps[spl_object_id($source)] ?? []) : [];
    }

    /**
     * Reserve the next object ID and store a value at it directly (used for the
     * merger's own catalog / page-tree nodes).
     *
     * @return int the assigned newId
     */
    public function allocate(mixed $value): int
    {
        $id = $this->nextId++;
        $this->objects[$id] = $value;
        $this->changed[$id] = true;
        return $id;
    }

    public function set(int $id, mixed $value): void
    {
        $this->objects[$id] = $value;
        $this->changed[$id] = true;
    }

    /**
     * The object number in `$source` a newId was imported from; null for an
     * allocated object or one imported from another source.
     */
    public function sourceNumber(int $id, ReaderDocument $source): ?int
    {
        $origin = $this->origins[$id] ?? null;

        return $origin !== null && $origin[0] === $source ? $origin[1] : null;
    }

    /**
     * NewIds changed or created after import — what an incremental update
     * has to write.
     *
     * @return list<int>
     */
    public function changedIds(): array
    {
        return array_keys($this->changed);
    }

    public function get(int $id): mixed
    {
        return $this->objects[$id] ?? null;
    }

    /**
     * Import the source object with the given number, returning a reference to
     * its new ID (deduplicated within the current source).
     */
    public function importObject(int $sourceNumber): PdfReference
    {
        if (isset($this->sourceMap[$sourceNumber])) {
            return new PdfReference($this->sourceMap[$sourceNumber], 0);
        }
        if ($this->source === null) {
            throw new \LogicException('ObjectImporter::useSource() must be called first');
        }

        $id = $this->nextId++;
        $this->sourceMap[$sourceNumber] = $id;
        $this->origins[$id] = [$this->source, $sourceNumber];
        $this->objects[$id] = PdfNull::instance(); // placeholder for cycles

        $this->objects[$id] = $this->importObjectBody($this->source->getObject($sourceNumber));

        return new PdfReference($id, 0);
    }

    /**
     * Import the body of a top-level object *in place* at its reserved ID.
     *
     * Crucially, a stream stays a stream (it already owns this object ID) — it
     * must NOT be routed through {@see importValue()}, which re-allocates a
     * fresh object for a stream and returns a reference to it. Doing so would
     * leave the reserved ID holding a mere `N G R` (a reference-to-a-reference)
     * — which real PDF readers reject on e.g. /Contents ("weird page
     * contents", blank pages), even though a lenient reader dereferences it.
     */
    private function importObjectBody(mixed $value): mixed
    {
        if ($value instanceof PdfStream) {
            return new PdfStream($this->importDictionary($value->dict), $value->raw);
        }
        if ($value instanceof PdfDictionary) {
            return $this->importDictionary($value);
        }
        if (is_array($value)) {
            return array_map(fn ($v) => $this->importValue($v), $value);
        }
        if ($value instanceof PdfReference) {
            return $this->importObject($value->number);
        }
        return $value;
    }

    /**
     * Deep-copy a value nested inside a dictionary or array, importing any
     * references it contains and promoting any inline stream to its own
     * indirect object (streams must be indirect).
     */
    public function importValue(mixed $value): mixed
    {
        if ($value instanceof PdfReference) {
            return $this->importObject($value->number);
        }
        if ($value instanceof PdfStream) {
            $id = $this->allocate(PdfNull::instance());
            $this->objects[$id] = new PdfStream(
                $this->importDictionary($value->dict),
                $value->raw,
            );
            return new PdfReference($id, 0);
        }
        if ($value instanceof PdfDictionary) {
            return $this->importDictionary($value);
        }
        if (is_array($value)) {
            return array_map(fn ($v) => $this->importValue($v), $value);
        }
        return $value;
    }

    private function importDictionary(PdfDictionary $dict): PdfDictionary
    {
        $items = [];
        foreach ($dict->all() as $key => $value) {
            $items[$key] = $this->importValue($value);
        }
        return new PdfDictionary($items);
    }

    /**
     * All imported and allocated objects, keyed by newId (contiguous from 1).
     *
     * @return array<int,mixed>
     */
    public function objects(): array
    {
        return $this->objects;
    }

    public function count(): int
    {
        return $this->nextId - 1;
    }
}
