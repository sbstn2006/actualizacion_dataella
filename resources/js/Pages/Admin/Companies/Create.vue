<script setup>
import { useForm, Link } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    nit: '',
    country: '',
    city: '',
    address: '',
    phone: '',
    website: '',
    prefix: '',
    commercial_status: 'client',
    notes: '',
    reason: '',
    emails: [
        { email: '', is_primary: true },
    ],
});

function addEmail() {
    form.emails.push({
        email: '',
        is_primary: form.emails.length === 0,
    });
}

function removeEmail(index) {
    if (form.emails.length <= 1) {
        return;
    }

    const wasPrimary = form.emails[index].is_primary;
    form.emails.splice(index, 1);

    if (wasPrimary && form.emails.length > 0 && !form.emails.some((e) => e.is_primary)) {
        form.emails[0].is_primary = true;
    }
}

function setPrimaryEmail(index) {
    form.emails.forEach((item, idx) => {
        item.is_primary = idx === index;
    });
}

function submit() {
    form.post('/admin/companies');
}
</script>

<template>
    <div class="max-w-4xl mx-auto py-8 px-4 space-y-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-semibold">Crear Cliente / Empresa</h1>
            <Link href="/admin/companies" class="text-sm underline">
                Volver al listado
            </Link>
        </div>

        <form @submit.prevent="submit" class="space-y-6 bg-white p-6 rounded shadow">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium mb-1">Nombre / Razón social *</label>
                    <input v-model="form.name" type="text" class="w-full border rounded px-3 py-2" />
                    <p v-if="form.errors.name" class="text-sm text-red-600 mt-1">{{ form.errors.name }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">NIT</label>
                    <input v-model="form.nit" type="text" class="w-full border rounded px-3 py-2" />
                    <p v-if="form.errors.nit" class="text-sm text-red-600 mt-1">{{ form.errors.nit }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Tipo comercial</label>
                    <select v-model="form.commercial_status" class="w-full border rounded px-3 py-2">
                        <option value="client">Cliente</option>
                        <option value="lead">Lead</option>
                    </select>
                    <p v-if="form.errors.commercial_status" class="text-sm text-red-600 mt-1">
                        {{ form.errors.commercial_status }}
                    </p>
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">País</label>
                    <input v-model="form.country" type="text" class="w-full border rounded px-3 py-2" />
                    <p v-if="form.errors.country" class="text-sm text-red-600 mt-1">{{ form.errors.country }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Ciudad</label>
                    <input v-model="form.city" type="text" class="w-full border rounded px-3 py-2" />
                    <p v-if="form.errors.city" class="text-sm text-red-600 mt-1">{{ form.errors.city }}</p>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium mb-1">Dirección</label>
                    <input v-model="form.address" type="text" class="w-full border rounded px-3 py-2" />
                    <p v-if="form.errors.address" class="text-sm text-red-600 mt-1">{{ form.errors.address }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Teléfono</label>
                    <input v-model="form.phone" type="text" class="w-full border rounded px-3 py-2" />
                    <p v-if="form.errors.phone" class="text-sm text-red-600 mt-1">{{ form.errors.phone }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Sitio web</label>
                    <input v-model="form.website" type="text" class="w-full border rounded px-3 py-2" />
                    <p v-if="form.errors.website" class="text-sm text-red-600 mt-1">{{ form.errors.website }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Prefijo</label>
                    <input v-model="form.prefix" type="text" class="w-full border rounded px-3 py-2" />
                    <p v-if="form.errors.prefix" class="text-sm text-red-600 mt-1">{{ form.errors.prefix }}</p>
                </div>
            </div>

            <div class="space-y-3 border-t pt-4">
                <div class="flex items-center justify-between">
                    <label class="block text-sm font-medium">Correos electrónicos de contacto</label>
                    <button
                        type="button"
                        @click="addEmail"
                        class="text-sm px-3 py-1 border rounded hover:bg-gray-50"
                    >
                        + Agregar correo
                    </button>
                </div>

                <div
                    v-for="(item, index) in form.emails"
                    :key="index"
                    class="flex flex-wrap items-center gap-3"
                >
                    <input
                        v-model="item.email"
                        type="email"
                        placeholder="correo@empresa.com"
                        class="flex-1 min-w-[220px] border rounded px-3 py-2"
                    />
                    <label class="inline-flex items-center gap-1.5 text-sm">
                        <input
                            type="radio"
                            name="primary_email"
                            :checked="item.is_primary"
                            @change="setPrimaryEmail(index)"
                        />
                        Principal
                    </label>
                    <button
                        v-if="form.emails.length > 1"
                        type="button"
                        @click="removeEmail(index)"
                        class="text-sm text-red-600 px-2 py-1"
                    >
                        Quitar
                    </button>
                    <p v-if="form.errors[`emails.${index}.email`]" class="w-full text-sm text-red-600">
                        {{ form.errors[`emails.${index}.email`] }}
                    </p>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Observaciones</label>
                <textarea v-model="form.notes" rows="3" class="w-full border rounded px-3 py-2" />
                <p v-if="form.errors.notes" class="text-sm text-red-600 mt-1">{{ form.errors.notes }}</p>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Motivo de registro (auditoría)</label>
                <input v-model="form.reason" type="text" class="w-full border rounded px-3 py-2" />
                <p v-if="form.errors.reason" class="text-sm text-red-600 mt-1">{{ form.errors.reason }}</p>
            </div>

            <div class="flex justify-end gap-3 pt-2">
                <Link href="/admin/companies" class="px-4 py-2 border rounded">
                    Cancelar
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-4 py-2 bg-gray-900 text-white rounded disabled:opacity-50"
                >
                    Guardar cliente
                </button>
            </div>
        </form>
    </div>
</template>