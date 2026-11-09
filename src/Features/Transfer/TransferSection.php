<?php
namespace Bookster\Features\Transfer;

/**
 * One kind of data in a site export file (services, agents, settings, ...).
 *
 * Exported rows keep their source IDs as `ref`, and links between records use those refs,
 * so an import can point them at the new records through an IdMap.
 */
interface TransferSection {

    /** Key under `sections` in the export file. */
    public function key(): string;

    /** False when the add-on that owns this data is not active. */
    public function is_available(): bool;

    /** @return array JSON-ready data. */
    public function export(): array;

    /**
     * Add the section's records as new copies. Bad rows are skipped and reported; the rest still import.
     *
     * Does not check is_available(): the caller decides whether the section runs.
     *
     * @param  array $data         Section data, as export() returns it. Rows without `ref` import without links.
     * @param  IdMap $map          Refs of records imported by earlier sections; this section adds its own.
     * @param  bool  $as_demo_data True for setup-wizard data: records and covers are tracked for its cleanup.
     * @return SectionResult
     */
    public function import( array $data, IdMap $map, bool $as_demo_data ): SectionResult;
}
