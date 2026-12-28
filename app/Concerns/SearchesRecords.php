<?php

namespace App\Concerns;

use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Búsqueda y paginación comunes a los listados.
 */
trait SearchesRecords
{
    use WithPagination;

    #[Url(as: 'buscar', except: '')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Patrón LIKE en el que % y _ se buscan como texto normal.
     */
    protected function searchPattern(): string
    {
        return '%'.addcslashes(trim($this->search), '%_\\').'%';
    }

    /**
     * Recorta los campos indicados antes de validarlos.
     */
    protected function trimFields(string ...$fields): void
    {
        foreach ($fields as $field) {
            $this->{$field} = trim($this->{$field});
        }
    }
}
