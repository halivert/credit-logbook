<script setup lang="ts">
import type { Money } from "@/types"
import type { Pocket } from "@/Components/Savings/types"
import { Head, router, useForm } from "@inertiajs/vue3"
import { computed, nextTick, ref, watch } from "vue"
import { useFormat } from "@/format"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import InputError from "@/Components/InputError.vue"
import TextInput from "@/Components/TextInput.vue"
import PocketRow from "@/Components/Savings/PocketRow.vue"
import TourDialog from "@/Components/Tour/TourDialog.vue"
import DispersionTour from "@/Components/Savings/DispersionTour.vue"

const props = defineProps<{
    pockets: Pocket[]
    /** What the pockets have, as typed in from the bank */
    inPockets: Money
    /** saved − paid − replenish */
    expected: Money
    saved: Money
    /** Already paid of the closings owed */
    paid: Money
    /** Owed to the pockets */
    replenish: Money
    /** inPockets − expected: positive is more, negative missing */
    difference: Money
    /** Left to pay of the cards' closings owed */
    toPay: Money
    /** What's being split */
    amount: Money
    split: { pocket_id: string; name: string; amount: Money }[]
}>()

const { toCurrency } = useFormat()

const difference = computed(() => Number(props.difference))

// The split is calculated on the server: asked again as the amount changes
const amount = ref(String(Number(props.amount) || ""))
let timer: ReturnType<typeof setTimeout> | undefined

watch(amount, (value) => {
    clearTimeout(timer)
    timer = setTimeout(() => {
        router.get(
            route("dispersion.index"),
            value === "" ? {} : { monto: value },
            {
                only: ["amount", "split"],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        )
    }, 300)
})

// Adding one
const adding = ref(false)
const nameInput = ref<InstanceType<typeof TextInput> | null>(null)
const form = useForm({ name: "", balance: "" })

async function add() {
    adding.value = true
    await nextTick()
    nameInput.value?.focus()
}

function store() {
    form.post(route("pockets.store"), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
            adding.value = false
        },
    })
}
</script>

<template>
    <Head title="Dispersión" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-large sm:text-title text-ink">Dispersión</h2>
                <!-- Empty, it's offered below as the way to start -->
                <TourDialog v-if="pockets.length" title="Así funciona Dispersión">
                    <DispersionTour />
                </TourDialog>
            </div>
        </template>

        <div class="py-6 sm:py-12">
            <div class="max-w-3xl mx-auto px-4 sm:px-6 space-y-8">
                <p class="reading text-small text-muted">
                    Anota cuánto tiene cada apartado según tu banco. Aquí ves
                    si cuadra con lo guardado y cuánto saca cada uno para
                    pagar.
                </p>

                <dl
                    v-if="pockets.length"
                    class="card is-compact grid grid-cols-2 gap-4"
                >
                    <div>
                        <dt class="text-note text-muted">En apartados</dt>
                        <dd class="text-large">{{ toCurrency(inPockets) }}</dd>
                    </div>
                    <div>
                        <dt class="text-note text-muted">Deberían tener</dt>
                        <dd class="text-large">{{ toCurrency(expected) }}</dd>
                    </div>
                    <div class="col-span-2">
                        <dt class="sr-only">Diferencia</dt>
                        <dd class="text-note text-muted">
                            Guardado {{ toCurrency(saved) }} − ya pagado
                            {{ toCurrency(paid) }} − por reponer
                            {{ toCurrency(replenish) }}
                        </dd>
                        <dd
                            class="text-small"
                            :class="difference === 0 ? 'text-success' : 'text-warning'"
                        >
                            <template v-if="difference === 0">
                                Cuadra con lo guardado.
                            </template>
                            <template v-else-if="difference > 0">
                                Sobran {{ toCurrency(difference) }}: algo
                                guardado o pagado sin marcar.
                            </template>
                            <template v-else>
                                Faltan {{ toCurrency(-difference) }}: algo
                                marcado que no está, o salió sin anotarse en
                                "Por reponer".
                            </template>
                        </dd>
                    </div>
                </dl>

                <section class="space-y-4" aria-labelledby="pockets-title">
                    <h3 id="pockets-title" class="section-label text-body px-1">
                        Apartados
                    </h3>

                    <ul v-if="pockets.length" class="card is-list">
                        <PocketRow
                            v-for="pocket in pockets"
                            :key="pocket.id"
                            :pocket="pocket"
                        />
                    </ul>
                    <div v-else class="card is-empty text-center space-y-3">
                        <p class="text-small text-muted">
                            Aún no tienes apartados. Agrega cada uno con lo que
                            tiene según tu banco.
                        </p>
                        <TourDialog title="Así funciona Dispersión" prominent>
                            <DispersionTour />
                        </TourDialog>
                    </div>

                    <form
                        v-if="adding"
                        class="card is-compact space-y-2"
                        @submit.prevent="store"
                    >
                        <div class="flex items-start gap-2">
                            <TextInput
                                ref="nameInput"
                                v-model="form.name"
                                class="min-w-0 flex-1"
                                maxlength="255"
                                placeholder="Nombre"
                                required
                                aria-label="Nombre del apartado"
                            />
                            <TextInput
                                v-model="form.balance"
                                type="number"
                                inputmode="decimal"
                                step="0.01"
                                min="0"
                                class="w-32"
                                placeholder="Saldo"
                                required
                                aria-label="Cuánto tiene"
                            />
                        </div>
                        <InputError :message="form.errors.name ?? form.errors.balance" />
                        <div class="flex gap-2">
                            <button
                                type="submit"
                                class="btn is-primary"
                                :disabled="form.processing"
                            >
                                Agregar
                            </button>
                            <button type="button" class="btn" @click="adding = false">
                                Cancelar
                            </button>
                        </div>
                    </form>
                    <button v-else type="button" class="btn" @click="add">
                        Agregar apartado
                    </button>
                </section>

                <section
                    v-if="pockets.length > 1"
                    class="space-y-4"
                    aria-labelledby="split-title"
                >
                    <header class="px-1">
                        <h3 id="split-title" class="section-label text-body">
                            Repartir un pago
                        </h3>
                        <p class="text-note text-muted">
                            Cada apartado paga la parte del total que tiene.
                            Por pagar de tus tarjetas:
                            {{ toCurrency(toPay) }}.
                        </p>
                    </header>

                    <div class="card is-compact space-y-3">
                        <label for="split-amount" class="block font-medium">
                            Monto
                        </label>
                        <TextInput
                            id="split-amount"
                            v-model="amount"
                            type="number"
                            inputmode="decimal"
                            step="0.01"
                            min="0"
                            class="w-full"
                        />
                        <ul class="space-y-1 text-small">
                            <li
                                v-for="part in split"
                                :key="part.pocket_id"
                                class="flex justify-between gap-3"
                            >
                                <span class="truncate">{{ part.name }} saca</span>
                                <span class="font-semibold">
                                    {{ toCurrency(part.amount) }}
                                </span>
                            </li>
                        </ul>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
