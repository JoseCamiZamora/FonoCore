{{-- Los cinco campos de una empresa (HC-F1-02). Espera un Form Object EmpresaForm en $form. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <flux:input wire:model="form.razon_social" label="Razón social" required maxlength="200" autocomplete="organization" />
    </div>

    <flux:input
        wire:model="form.nit"
        label="NIT"
        required
        inputmode="numeric"
        maxlength="20"
        description:trailing="Solo dígitos, sin dígito de verificación."
    />

    <flux:input wire:model="form.telefono" label="Teléfono" type="tel" required maxlength="30" placeholder="Fijo o celular" />

    <div class="sm:col-span-2">
        <flux:input wire:model="form.representante_legal" label="Representante legal" required maxlength="150" placeholder="Nombre completo" />
    </div>

    <div class="sm:col-span-2">
        <flux:input wire:model="form.direccion" label="Dirección" required maxlength="200" placeholder="Dirección y ciudad" />
    </div>
</div>
