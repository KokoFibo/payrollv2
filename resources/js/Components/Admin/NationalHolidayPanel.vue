<script setup>
import { computed, ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { useConfirm } from "primevue/useconfirm";
import FormField from "@/Components/Admin/FormField.vue";
import EmptyState from "@/Components/Admin/EmptyState.vue";

const props = defineProps({
    holidays: { type: Array, required: true },
    canManage: { type: Boolean, default: false },
});

const confirm = useConfirm();
const dialogVisible = ref(false);
const editingHoliday = ref(null);
const search = ref("");
const selectedYear = ref("all");
const selectedStatus = ref("active");
const form = useForm({
    name: "",
    starts_on: "",
    ends_on: "",
    is_active: true,
});

const yearOptions = computed(() => [
    { value: "all", label: "Semua tahun" },
    ...Array.from(new Set(props.holidays.map((holiday) => holiday.year).filter(Boolean)))
        .sort((left, right) => right - left)
        .map((year) => ({ value: String(year), label: String(year) })),
]);

const filteredHolidays = computed(() => {
    const keyword = search.value.trim().toLocaleLowerCase("id-ID");

    return props.holidays.filter((holiday) => {
        if (keyword && !String(holiday.name ?? "").toLocaleLowerCase("id-ID").includes(keyword)) {
            return false;
        }

        if (selectedYear.value !== "all" && String(holiday.year) !== selectedYear.value) {
            return false;
        }

        if (selectedStatus.value === "active" && !holiday.is_active) {
            return false;
        }

        return selectedStatus.value !== "inactive" || !holiday.is_active;
    });
});

function openCreate() {
    editingHoliday.value = null;
    form.reset();
    form.clearErrors();
    form.is_active = true;
    dialogVisible.value = true;
}

function openEdit(holiday) {
    editingHoliday.value = holiday;
    form.clearErrors();
    form.name = holiday.name ?? "";
    form.starts_on = holiday.starts_on ?? "";
    form.ends_on = holiday.ends_on ?? "";
    form.is_active = Boolean(holiday.is_active);
    dialogVisible.value = true;
}

function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogVisible.value = false;
        },
    };

    if (editingHoliday.value) {
        form.put(route("admin.holidays.update", editingHoliday.value.id), options);

        return;
    }

    form.post(route("admin.holidays.store"), options);
}

function removeHoliday(holiday) {
    confirm.require({
        message: `Hapus hari libur ${holiday.name || "tanpa nama"}?`,
        header: "Hapus kalender libur?",
        icon: "pi pi-exclamation-triangle",
        rejectLabel: "Batal",
        acceptLabel: "Hapus",
        rejectClass: "p-button-secondary p-button-outlined",
        acceptClass: "p-button-danger",
        accept: () => router.delete(
            route("admin.holidays.destroy", holiday.id),
            { preserveScroll: true },
        ),
    });
}

function formatDate(value) {
    if (!value) {
        return "-";
    }

    const [year, month, day] = value.split("-");

    return `${day}/${month}/${year}`;
}

</script>

<template>
    <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
        <template #title>
            <div class="flex flex-col gap-3 px-1 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-950 dark:text-white">Kalender Hari Libur Indonesia</h2>
                    <p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">
                        Hari libur nasional aktif dipakai sebagai acuan perhitungan attendance.
                    </p>
                </div>
                <Button v-if="canManage" label="Tambah hari libur" icon="pi pi-plus" @click="openCreate" />
            </div>
        </template>
        <template #content>
            <div class="mb-4 grid gap-3 sm:grid-cols-3">
                <InputText v-model="search" placeholder="Cari nama hari libur" class="w-full" />
                <Select v-model="selectedYear" :options="yearOptions" option-label="label" option-value="value" class="w-full" />
                <Select
                    v-model="selectedStatus"
                    :options="[
                        { value: 'active', label: 'Aktif' },
                        { value: 'inactive', label: 'Nonaktif' },
                        { value: 'all', label: 'Semua status' },
                    ]"
                    option-label="label"
                    option-value="value"
                    class="w-full"
                />
            </div>

            <DataTable :value="filteredHolidays" paginator :rows="12" :rows-per-page-options="[12, 25, 50]" scrollable>
                <template #empty>
                    <EmptyState title="Belum ada hari libur" description="Belum ada kalender yang cocok dengan filter." icon="pi pi-calendar" />
                </template>
                <Column field="name" header="Nama" frozen style="min-width: 270px">
                    <template #body="{ data }">
                        <p class="font-semibold text-slate-900 dark:text-white">{{ data.name || "-" }}</p>
                        <a
                            v-if="data.source_url"
                            :href="data.source_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="mt-1 inline-flex items-center gap-1 text-[11px] text-sky-600 hover:underline dark:text-sky-300"
                        >
                            {{ data.source || "Sumber resmi" }}
                            <i class="pi pi-external-link text-[9px]" />
                        </a>
                        <p v-else-if="data.source" class="mt-1 text-[11px] text-slate-400">{{ data.source }}</p>
                    </template>
                </Column>
                <Column header="Tanggal" style="min-width: 185px">
                    <template #body="{ data }">
                        {{ data.total_days > 1 ? `${formatDate(data.starts_on)} - ${formatDate(data.ends_on)}` : formatDate(data.starts_on) }}
                    </template>
                </Column>
                <Column field="year" header="Tahun" style="min-width: 85px" />
                <Column field="total_days" header="Hari" style="min-width: 75px" />
                <Column header="Status" style="min-width: 100px">
                    <template #body="{ data }">
                        <Tag :value="data.is_active ? 'Aktif' : 'Nonaktif'" :severity="data.is_active ? 'success' : 'secondary'" />
                    </template>
                </Column>
                <Column v-if="canManage" header="Aksi" style="width: 110px" align-frozen="right">
                    <template #body="{ data }">
                        <div class="flex justify-end gap-1">
                            <Button icon="pi pi-pencil" text rounded severity="secondary" aria-label="Edit hari libur" @click="openEdit(data)" />
                            <Button icon="pi pi-trash" text rounded severity="danger" aria-label="Hapus hari libur" @click="removeHoliday(data)" />
                        </div>
                    </template>
                </Column>
            </DataTable>
        </template>
    </Card>

    <Dialog
        v-model:visible="dialogVisible"
        :header="editingHoliday ? 'Edit kalender libur' : 'Tambah kalender libur'"
        modal
        class="w-full max-w-lg"
    >
        <form class="space-y-4" @submit.prevent="save">
            <FormField label="Nama" :error="form.errors.name" required>
                <InputText v-model="form.name" class="w-full" placeholder="Contoh: Hari Kemerdekaan" />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Tanggal mulai" :error="form.errors.starts_on" required>
                    <InputText v-model="form.starts_on" type="date" class="w-full" />
                </FormField>
                <FormField label="Tanggal selesai" :error="form.errors.ends_on" hint="Kosongkan jika hanya satu hari.">
                    <InputText v-model="form.ends_on" type="date" class="w-full" />
                </FormField>
            </div>
            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-800">
                <ToggleSwitch v-model="form.is_active" />
                <span>
                    <span class="block text-sm font-semibold text-slate-800 dark:text-slate-100">Aktif</span>
                    <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">
                        Hanya hari libur nasional aktif yang dipakai oleh perhitungan attendance.
                    </span>
                </span>
            </label>
            <div class="flex justify-end gap-2 pt-2">
                <Button type="button" label="Batal" severity="secondary" text @click="dialogVisible = false" />
                <Button type="submit" label="Simpan" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </Dialog>
</template>
