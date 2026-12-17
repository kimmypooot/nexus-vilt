<script setup>
import { computed, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppShell from '@cscro8/ui/Layouts/AppShell.vue';
import Button from '@cscro8/ui/Components/UI/Button.vue';
import { toast } from '@cscro8/ui/Composables/useDialog';

/** The signed-in frame: the kit's AppShell with FO Nexus's brand, menu and sign-out. */
const page = usePage();
const permissions = computed(() => page.props.auth.user?.permissions ?? []);

// Spike nav: only the migrated module. The full menu moves over from app/Config/navigation.php.
const navItems = [{ label: 'Documents Tracking', href: '/correspondence', icon: 'documentText', permission: 'correspondence.view' }];
const isPermitted = (item) => !item.permission || permissions.value.includes(item.permission);

// Server flash messages become toasts (errors stay until dismissed).
watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error);
    },
    { immediate: true },
);

const signOut = () => router.post('/logout');
</script>

<template>
    <AppShell :nav-items="navItems" :nav="{ isPermitted, roots: [] }" home-href="/correspondence" storage-key="fo-nexus-sidebar" default-open>
        <template #brand>
            <span class="text-base font-semibold text-primary">FO Nexus</span>
        </template>
        <template #actions>
            <span class="hidden text-sm text-text sm:inline">{{ page.props.auth.user?.name }}</span>
            <Button variant="ghost" size="sm" icon="logout" @click="signOut">Sign out</Button>
        </template>
        <main class="mx-auto w-full max-w-7xl p-4 sm:p-6">
            <slot />
        </main>
    </AppShell>
</template>
