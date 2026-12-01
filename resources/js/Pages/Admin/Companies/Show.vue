<script setup>
import { useForm, Link } from '@inertiajs/vue3';

const props = defineProps({
    company: {
        type: Object,
        required: true,
    },
    canManageCompany: {
        type: Boolean,
        default: false,
    },
});

const initialEmails = Array.isArray(props.company.emails) && props.company.emails.length > 0
    ? props.company.emails.map((e) => ({
        email: e.email,
        is_primary: Boolean(e.is_primary),
    }))
    : [{ email: '', is_primary: true }];

const form = useForm({
    name: props.company.name ?? '',
    nit: props.company.nit ?? '',
    country: props.company.country ?? '',
    city: props.company.city ?? '',
    address: props.company.address ?? '',
    phone: props.company.phone ?? '',
    website: props.company.website ?? '',
    prefix: props.company.prefix ?? '',
    commercial_status: props.company.commercial_status ?? 'client',
    notes: props.company.notes ?? '',
    reason: '',
    emails: initialEmails,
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

function updateCompany() {
    form.put(`/admin/companies/${props.company.id}`);
}
</script>

<template>
    <div class="max-w-5xl mx-auto py-8 px-4 space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold">{{ company.name }}</h1>
                <p class="text-sm text-gray-600">
                    Tipo comercial: <strong>{{ company.commercial_status === 'lead' ? 'Lead' : 'Cliente' }}</strong>
                    · Estado: <strong>{{ company.status }}</strong>
                </p>
            </div>
            <Link href="/admin/companies" class="text-sm underline">
                Volver al listado
            </Link>
        </div>

        <form v-if="canManageCompany" @submit.prevent="updateCompany" class="space-y-6 bg-white p-6 rounded shadow">
            <h2 class="text-lg font-medium">Datos del cliente</h2>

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
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">País</label>
                    <input v-model="form.country" type="text" class="w-full border rounded px-3 py-2" />
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Ciudad</label>
                    <input v-model="form.city" type="text" class="w-full border rounded px-3 py-2" />
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium mb-1">Dirección</label>
                    <input v-model="form.address" type="text" class="w-full border rounded px-3 py-2" />
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Teléfono</label>
                    <input v-model="form.phone" type="text" class="w-full border rounded px-3 py-2" />
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Sitio web</label>
                    <input v-model="form.website" type="text" class="w-full border rounded px-3 py-2" />
                </div>

                <div>
                    <label class="block text-sm font-medium mb-1">Prefijo</label>
                    <input v-model="form.prefix" type="text" class="w-full border rounded px-3 py-2" />
                </div>
            </div>

            <div class="space-y-3 border-t pt-4">
                <div class="flex items-center justify-between">
                    <label class="block text-sm font-medium">Correos electrónicos</label>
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
                            name="show_primary_email"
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
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Observaciones</label>
                <textarea v-model="form.notes" rows="3" class="w-full border rounded px-3 py-2" />
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Motivo de actualización (auditoría)</label>
                <input v-model="form.reason" type="text" class="w-full border rounded px-3 py-2" />
            </div>

            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-4 py-2 bg-gray-900 text-white rounded disabled:opacity-50"
                >
                    Guardar cambios
                </button>
            </div>
        </form>
    </div>
</template>