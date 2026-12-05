<script setup lang="ts">
import GuestLayout from "@/Layouts/GuestLayout.vue"
import PrimaryButton from "@/Components/PrimaryButton.vue"
import { Head, useForm } from "@inertiajs/vue3"

const props = defineProps<{
    /** The signed link itself: the button posts to it */
    action: string
}>()

const form = useForm({})
</script>

<template>
    <GuestLayout>
        <Head title="Recupera tu cuenta" />

        <h1 class="text-title">Recupera tu cuenta</h1>
        <p class="mt-1 mb-4 text-small text-muted">
            Si no reconoces lo que te avisamos por correo, al continuar:
        </p>

        <ul class="mb-4 list-disc space-y-1 pl-5 text-small">
            <li>
                Tu cuenta vuelve al correo donde recibiste el aviso, y se
                cancela un cambio de correo o un borrado pendiente.
            </li>
            <li>Se cierran todas las sesiones, también la de quien lo pidió.</li>
            <li>
                Se quitan tus passkeys y la verificación en dos pasos; vuelve a
                activarlas después.
            </li>
            <li>Eliges una contraseña nueva.</li>
        </ul>

        <form @submit.prevent="form.post(props.action)">
            <PrimaryButton
                class="w-full justify-center"
                :disabled="form.processing"
                >Recuperar mi cuenta</PrimaryButton
            >
        </form>
    </GuestLayout>
</template>
