<script setup>
import { Head } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import PageHeader from "@/Components/Admin/PageHeader.vue";
import NationalHolidayPanel from "@/Components/Admin/NationalHolidayPanel.vue";

defineProps({
    holidays: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
});
</script>

<template>
    <Head title="Hari Libur" />

    <AdminLayout>
        <div class="space-y-6">
            <PageHeader
                title="Hari Libur"
                description="Kelola kalender libur nasional dan cuti bersama Indonesia."
                eyebrow="Work calendar"
            />

            <NationalHolidayPanel :holidays="holidays" :can-manage="canManage" />
        </div>
    </AdminLayout>
</template>
