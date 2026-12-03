
<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    nit: '',
    dv: '',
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

    if (
        wasPrimary &&
        form.emails.length > 0 &&
        !form.emails.some((email) => email.is_primary)
    ) {
        form.emails[0].is_primary = true;
    }
}

function setPrimaryEmail(index) {
    form.emails.forEach((email, idx) => {
        email.is_primary = idx === index;
    });
}

function createCompany() {
    form.post('/admin/companies');
}
</script>

<template>
    <Head title="Crear empresa - DATAella" />

    <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
        <div class="mx-auto flex max-w-4xl flex-col gap-6">

            <header class="flex flex-col gap-2 border-b border-[#dbe4ea] pb-5">
                <Link
                    href="/admin/companies"
                    class="text-sm font-semibold text-[#790000] hover:underline"
                >
                    Volver a empresas
                </Link>

                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">
                    Administración DATAella
                </p>

                <h1 class="text-2xl font-bold text-[#18364b]">
                    Crear empresa
                </h1>

                <p class="text-sm text-[#627d91]">
                    La creación está reservada a actores con alcance global autorizado.
                </p>
            </header>

            <form
                class="flex flex-col gap-5 rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7"
                @submit.prevent="createCompany"
            >

                <!-- Información general -->
                <h2 class="font-bold text-[#18364b]">
                    Información general
                </h2>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">

                    <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73] md:col-span-2">
                        Nombre / Razón social *
                        <input
                            v-model="form.name"
                            required
                            maxlength="255"
                            autocomplete="organization"
                            class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000]"
                        />
                        <span v-if="form.errors.name" role="alert" class="font-normal text-[#790000]">
                            {{ form.errors.name }}
                        </span>
                    </label>

                    <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                        Tipo comercial
                        <select
                            v-model="form.commercial_status"
                            class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                        >
                            <option value="client">Cliente</option>
                            <option value="lead">Lead</option>
                        </select>
                        <span v-if="form.errors.commercial_status" role="alert" class="font-normal text-[#790000]">
                            {{ form.errors.commercial_status }}
                        </span>
                    </label>

                </div>

                <!-- Identificación tributaria -->
                <div class="border-t border-[#dbe4ea] pt-5">
                    <h2 class="mb-4 font-bold text-[#18364b]">
                        Identificación tributaria
                    </h2>

                    <div class="grid grid-cols-[1fr_5rem] gap-3">

                        <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                            NIT (sin puntos ni guiones)
                            <input
                                v-model="form.nit"
                                inputmode="numeric"
                                maxlength="15"
                                pattern="[0-9]{1,15}"
                                class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000]"
                            />
                            <span v-if="form.errors.nit" role="alert" class="font-normal text-[#790000]">
                                {{ form.errors.nit }}
                            </span>
                        </label>

                        <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                            DV
                            <input
                                v-model="form.dv"
                                inputmode="numeric"
                                maxlength="1"
                                pattern="[0-9]"
                                class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000]"
                            />
                            <span v-if="form.errors.dv" role="alert" class="font-normal text-[#790000]">
                                {{ form.errors.dv }}
                            </span>
                        </label>

                    </div>
                </div>

                <!-- Ubicación -->
                <div class="border-t border-[#dbe4ea] pt-5">
                    <h2 class="mb-4 font-bold text-[#18364b]">
                        Ubicación
                    </h2>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                        <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                            País
                            <input
                                v-model="form.country"
                                maxlength="100"
                                class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                            />
                            <span v-if="form.errors.country" class="font-normal text-[#790000]">
                                {{ form.errors.country }}
                            </span>
                        </label>

                        <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                            Ciudad
                            <input
                                v-model="form.city"
                                maxlength="100"
                                class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                            />
                            <span v-if="form.errors.city" class="font-normal text-[#790000]">
                                {{ form.errors.city }}
                            </span>
                        </label>

                        <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73] md:col-span-2">
                            Dirección
                            <input
                                v-model="form.address"
                                maxlength="255"
                                class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                            />
                            <span v-if="form.errors.address" class="font-normal text-[#790000]">
                                {{ form.errors.address }}
                            </span>
                        </label>

                    </div>
                </div>

                <!-- Contacto -->
                <div class="border-t border-[#dbe4ea] pt-5">
                    <h2 class="mb-4 font-bold text-[#18364b]">
                        Información de contacto
                    </h2>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                        <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                            Teléfono
                            <input
                                v-model="form.phone"
                                maxlength="50"
                                class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                            />
                            <span v-if="form.errors.phone" class="font-normal text-[#790000]">
                                {{ form.errors.phone }}
                            </span>
                        </label>

                        <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                            Prefijo
                            <input
                                v-model="form.prefix"
                                maxlength="20"
                                class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                            />
                            <span v-if="form.errors.prefix" class="font-normal text-[#790000]">
                                {{ form.errors.prefix }}
                            </span>
                        </label>

                        <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73] md:col-span-2">
                            Sitio web
                            <input
                                v-model="form.website"
                                maxlength="255"
                                class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                            />
                            <span v-if="form.errors.website" class="font-normal text-[#790000]">
                                {{ form.errors.website }}
                            </span>
                        </label>

                    </div>
                </div>

                <!-- Correos electrónicos -->
                <div class="border-t border-[#dbe4ea] pt-5">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-bold text-[#18364b]">
                            Correos electrónicos de contacto
                        </h2>

                        <button
                            type="button"
                            @click="addEmail"
                            class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-semibold hover:bg-[#f3f6f8]"
                        >
                            + Agregar correo
                        </button>
                    </div>

                    <div
                        v-for="(item, index) in form.emails"
                        :key="index"
                        class="mb-3 flex flex-wrap items-center gap-3"
                    >
                        <input
                            v-model="item.email"
                            type="email"
                            maxlength="255"
                            placeholder="correo@empresa.com"
                            class="min-w-[220px] flex-1 rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                        />

                        <label class="inline-flex items-center gap-2 text-sm">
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
                            class="text-sm font-semibold text-[#790000] hover:underline"
                        >
                            Quitar
                        </button>

                        <p
                            v-if="form.errors[`emails.${index}.email`]"
                            role="alert"
                            class="w-full text-sm text-[#790000]"
                        >
                            {{ form.errors[`emails.${index}.email`] }}
                        </p>
                    </div>

                    <p v-if="form.errors.emails" class="text-sm text-[#790000]">
                        {{ form.errors.emails }}
                    </p>
                </div>

                <!-- Observaciones -->
                <div class="border-t border-[#dbe4ea] pt-5">
                    <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                        Observaciones
                        <textarea
                            v-model="form.notes"
                            rows="3"
                            maxlength="5000"
                            class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                        />
                        <span v-if="form.errors.notes" class="font-normal text-[#790000]">
                            {{ form.errors.notes }}
                        </span>
                    </label>
                </div>

                <!-- Auditoría -->
                <div>
                    <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                        Motivo de registro (auditoría)
                        <textarea
                            v-model="form.reason"
                            rows="3"
                            maxlength="5000"
                            class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm"
                        />
                        <span v-if="form.errors.reason" role="alert" class="font-normal text-[#790000]">
                            {{ form.errors.reason }}
                        </span>
                    </label>
                </div>

                <!-- Acciones -->
                <div class="flex flex-wrap items-center gap-3 border-t border-[#dbe4ea] pt-5">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {{ form.processing ? 'Guardando...' : 'Crear empresa' }}
                    </button>

                    <Link
                        href="/admin/companies"
                        class="text-sm font-semibold text-[#627d91] hover:underline"
                    >
                        Cancelar
                    </Link>
                </div>

            </form>
        </div>
    </main>
</template>
