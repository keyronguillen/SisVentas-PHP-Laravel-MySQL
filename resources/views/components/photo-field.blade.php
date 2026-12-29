{{-- Va dentro de un formulario con x-data="photoForm". --}}
<div class="flex flex-col items-start gap-2">
    <flux:label>Foto</flux:label>
    <div class="flex items-center gap-4">
        <img x-show="url" x-bind:src="url || null" alt="Foto del artículo" class="size-24 shrink-0 rounded-lg bg-white object-contain ring-1 ring-zinc-200 dark:ring-zinc-600" style="display: none">
        <span x-show="! url" class="flex size-24 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-400 dark:bg-zinc-600">
            <flux:icon.photo variant="outline" class="size-8" />
        </span>
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" type="button" x-on:click="$refs.photo.click()" x-bind:disabled="busy">
                <span x-text="busy ? 'Subiendo…' : (url ? 'Cambiar foto' : 'Elegir foto')">Elegir foto</span>
            </flux:button>
            <flux:button size="sm" type="button" variant="ghost" x-show="url && ! busy" x-on:click="remove" style="display: none">Quitar foto</flux:button>
        </div>
        <input type="file" accept="image/*" x-ref="photo" x-on:change="choose" class="hidden" aria-label="Foto del artículo">
    </div>
    <p x-show="error" x-text="error" role="alert" class="text-sm font-medium text-red-500 dark:text-red-400" style="display: none"></p>
    <flux:error name="photo" />
</div>
