<script setup lang="ts">
import GuestLayout from "@/Layouts/GuestLayout.vue"
import PrimaryButton from "@/Components/PrimaryButton.vue"
import { useFormat } from "@/format"
import { Head, useForm } from "@inertiajs/vue3"

const props = defineProps<{
    /** The signed link itself: the button posts to it */
    action: string
    /** null when it's no longer going to be deleted */
    deleteAt: string | null
}>()

const { toDateTime } = useFormat()

const form = useForm({})
</script>

<template>
    <GuestLayout>
        <Head title="No borrar mi cuenta" />

        <h1 class="text-title">No borrar mi cuenta</h1>

        <template v-if="props.deleteAt">
            <p class="mt-1 mb-4 text-small text-muted">
                Tu cuenta se borrará el {{ toDateTime(props.deleteAt) }}. Si
                no fuiste tú quien lo pidió, cancélalo y luego cambia tu
                contraseña: alguien más la conoce.
            </p>

            <form @submit.prevent="form.post(props.action)">
                <PrimaryButton
                    class="w-full justify-center"
                    :disabled="form.processing"
                    >No borrar mi cuenta</PrimaryButton
                >
            </form>
        </template>

        <p v-else class="mt-1 text-small text-muted">
            Tu cuenta ya no se va a borrar.
        </p>
    </GuestLayout>
</template>
