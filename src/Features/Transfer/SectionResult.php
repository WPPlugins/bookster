<?php
namespace Bookster\Features\Transfer;

/**
 * Outcome of importing one section: what was created, what was skipped, and why.
 */
class SectionResult {

    /** @var int */
    private $imported = 0;

    /** @var int */
    private $skipped = 0;

    /** @var array<string, array<int|string>> type => created IDs */
    private $created = [];

    /** @var array{item: string, message: string}[] Records not imported. */
    private $errors = [];

    /** @var array{item: string, message: string}[] Records imported with changes. */
    private $warnings = [];

    /**
     * A main record of the section (a service, an agent, ...). Counts toward `imported`.
     *
     * @param string     $type
     * @param int|string $id
     */
    public function add_imported( string $type, $id ): void {
        ++$this->imported;
        $this->add_created( $type, $id );
    }

    /**
     * A supporting record (a category, ...). Does not count toward `imported`.
     *
     * @param string     $type
     * @param int|string $id
     */
    public function add_created( string $type, $id ): void {
        $this->created[ $type ][] = $id;
    }

    /**
     * @param string $item
     * @param string $message
     * @param int    $count   Records not imported.
     */
    public function skip( string $item, string $message, int $count = 1 ): void {
        $this->skipped += $count;
        $this->errors[] = [
            'item'    => $item,
            'message' => $message,
        ];
    }

    /**
     * A record was imported, but changed on the way in (a link dropped, disabled, ...).
     *
     * @param string $item
     * @param string $message
     */
    public function warn( string $item, string $message ): void {
        $this->warnings[] = [
            'item'    => $item,
            'message' => $message,
        ];
    }

    /**
     * @param  string $type
     * @return array<int|string>
     */
    public function created( string $type ): array {
        return $this->created[ $type ] ?? [];
    }

    public function imported(): int {
        return $this->imported;
    }

    /**
     * @return array{imported: int, skipped: int, errors: array{item: string, message: string}[], warnings: array{item: string, message: string}[]}
     */
    public function to_array(): array {
        return [
            'imported' => $this->imported,
            'skipped'  => $this->skipped,
            'errors'   => $this->errors,
            'warnings' => $this->warnings,
        ];
    }
}
