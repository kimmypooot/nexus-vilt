<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import Card from '@cscro8/ui/Components/UI/Card.vue';
import TextInput from '@cscro8/ui/Components/Forms/TextInput.vue';
import PasswordInput from '@cscro8/ui/Components/Forms/PasswordInput.vue';

const form = useForm({ username: '', password: '' });
const submit = () => form.post('/login', { onFinish: () => form.reset('password') });
</script>

<template>
    <Head title="Sign in" />
    <div class="flex min-h-screen items-center justify-center bg-surface-muted p-4">
        <Card class="w-full max-w-sm" title="FO Nexus" description="Sign in to continue">
            <form class="space-y-4" @submit.prevent="submit">
                <TextInput id="username" v-model="form.username" label="Username" autocomplete="username" autofocus required :error="form.errors.username" :invalid="!!form.errors.username" />
                <PasswordInput id="password" v-model="form.password" label="Password" autocomplete="current-password" required :error="form.errors.password" />
                <Button type="submit" class="w-full" :loading="form.processing">Sign in</Button>
            </form>
        </Card>
    </div>
</template>
