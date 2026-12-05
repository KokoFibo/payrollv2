<script setup>
import { computed, reactive, ref } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { useConfirm } from "primevue/useconfirm";
import EmptyState from "@/Components/Admin/EmptyState.vue";
import FormField from "@/Components/Admin/FormField.vue";

const props = defineProps({
    adjustments: { type: Object, required: true },
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
    meta: { type: Object, required: true },
    operations: { type: Array, default: () => [] },
    canAdjustMinimumSalary: { type: Boolean, default: false },
});

const page = usePage();
const confirm = useConfirm();
const filterState = reactive({ ...props.filters });
const editDialogVisible = ref(false);
const editingEmployee = ref(null);
const form = useForm({
    new_salary: 0,
});
const canMutate = computed(() => (
    Number(page.props.auth?.user?.role) >= 7
    || !page.props.auth?.can?.mutationLocked
));
const currency = new Intl.NumberFormat("id-ID", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
});

function filterParams() {
    return {
        tab: "periodic",
        periodic_tenure: filterState.tenure,
        periodic_search: filterState.search,
        periodic_company: filterState.company_id,
        periodic_directorate: filterState.directorate_id,
        periodic_department: filterState.department_id,
        periodic_jabatan: filterState.jabatan_id,
    };
}

function applyFilters() {
    router.get(route("admin.employees.salary-adjustments.index"), filterParams(), {
        preserveScroll: true,
        preserveState: true,
    });
}

function resetFilters() {
    Object.assign(filterState, {
        tenure: 3,
        search: "",
        company_id: null,
        directorate_id: null,
        department_id: null,
        jabatan_id: null,
    });
    applyFilters();
}

function goToPage(targetPage) {
    router.get(route("admin.employees.salary-adjustments.index"), {
        ...filterParams(),
        periodic_page: targetPage,
    }, {
        preserveScroll: true,
        preserveState: true,
    });
}

function incrementAll() {
    confirm.require({
        message: "Tambahkan Rp100.000 ke seluruh karyawan pada hasil filter saat ini?",
        header: "Terapkan kenaikan gaji?",
        icon: "pi pi-exclamation-triangle",
        rejectLabel: "Batal",
        acceptLabel: "Terapkan",
        rejectClass: "p-button-secondary p-button-outlined",
        acceptClass: "p-button-warning",
        accept: () => router.post(
            route("admin.employees.salary-adjustments.periodic.increment"),
            filterParams(),
            { preserveScroll: true },
        ),
    });
}

function adjustMinimum() {
    confirm.require({
        message: "Ubah seluruh karyawan aktif bergaji di bawah Rp2.200.000 menjadi Rp2.200.000?",
        header: "Sesuaikan ke gaji minimum?",
        icon: "pi pi-exclamation-triangle",
        rejectLabel: "Batal",
        acceptLabel: "Sesuaikan",
        rejectClass: "p-button-secondary p-button-outlined",
        acceptClass: "p-button-danger",
        accept: () => router.post(
            route("admin.employees.salary-adjustments.periodic.minimum"),
            {},
            { preserveScroll: true },
        ),
    });
}

function exportRows() {
    const params = new URLSearchParams();

    Object.entries(filterParams()).forEach(([key, value]) => {
        if (value !== null && value !== "") {
            params.set(key, String(value));
        }
    });

    window.location.assign(
        `${route("admin.employees.salary-adjustments.periodic.export")}?${params.toString()}`,
    );
}

function undoOperation(operation) {
    confirm.require({
        message: `Batalkan operasi "${operation.action_label}" untuk ${operation.changed_rows} karyawan?`,
        header: "Undo penyesuaian gaji?",
        icon: "pi pi-replay",
        rejectLabel: "Batal",
        acceptLabel: "Undo",
        rejectClass: "p-button-secondary p-button-outlined",
        acceptClass: "p-button-danger",
        accept: () => router.post(
            route("admin.employees.salary-adjustments.periodic.undo"),
            { operation_id: operation.operation_id },
            { preserveScroll: true },
        ),
    });
}

function openEdit(employee) {
    editingEmployee.value = employee;
    form.clearErrors();
    form.new_salary = employee.base_salary;
    editDialogVisible.value = true;
}

function saveSalary() {
    if (!editingEmployee.value) {
        return;
    }

    form.transform((data) => ({
        ...data,
        ...filterParams(),
    }));
    form.put(
        route(
            "admin.employees.salary-adjustments.periodic.update",
            { karyawan: editingEmployee.value.uuid },
        ),
        {
            preserveScroll: true,
            onSuccess: () => {
                editDialogVisible.value = false;
            },
        },
    );
}

function money(value) {
    return value === null || value === undefined ? "-" : currency.format(value);
}

function formatDate(value) {
    if (!value) {
        return "-";
    }

    const [year, month, day] = value.split("-");

    return `${day}/${month}/${year}`;
}

function formatDateTime(value) {
    if (!value) {
        return "-";
    }

    return new Intl.DateTimeFormat("id-ID", {
        dateStyle: "medium",
        timeStyle: "short",
    }).format(new Date(value));
}
</script>

<template>
    <div class="space-y-4">
        <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-xs leading-5 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
            <p class="font-bold">Department yang dikecualikan: Customs Affairs dan GA.</p>
            <p class="mt-1">
                Karyawan pada kedua department tersebut tidak masuk daftar rekomendasi dan tidak terkena kenaikan massal.
            </p>
            <p class="mt-1">
                Data minimal bergabung {{ formatDate(meta.earliest_join_date) }}. Periode karyawan:
                <span class="font-semibold">{{ meta.period_label }}</span>.
                Gaji rekomendasi: <span class="font-semibold">{{ money(meta.recommendation) }}</span>.
            </p>
        </div>

        <Card
            v-if="operations.length"
            class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900"
        >
            <template #title>
                <div class="px-1">
                    <h2 class="text-base font-bold text-slate-950 dark:text-white">Operasi terakhir</h2>
                    <p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">
                        Undo membatalkan seluruh karyawan dalam satu operasi. Undo ditolak jika gaji sudah diubah kembali setelah operasi.
                    </p>
                </div>
            </template>
            <template #content>
                <DataTable :value="operations" size="small" scrollable>
                    <Column header="Waktu" style="min-width: 170px">
                        <template #body="{ data }">{{ formatDateTime(data.changed_at) }}</template>
                    </Column>
                    <Column header="Operasi" style="min-width: 210px">
                        <template #body="{ data }">
                            <p class="font-semibold text-slate-900 dark:text-white">{{ data.action_label }}</p>
                            <p class="text-xs text-slate-500">{{ data.reason || "-" }}</p>
                            <p class="mt-1 text-[11px] text-slate-400">
                                Undo tersedia sampai {{ formatDateTime(data.undo_expires_at) }}
                            </p>
                        </template>
                    </Column>
                    <Column header="Karyawan" style="min-width: 100px">
                        <template #body="{ data }">{{ data.changed_rows }}</template>
                    </Column>
                    <Column header="Dilakukan oleh" style="min-width: 150px">
                        <template #body="{ data }">{{ data.created_by || "-" }}</template>
                    </Column>
                    <Column header="Aksi" style="width: 100px" align-frozen="right">
                        <template #body="{ data }">
                            <Button
                                label="Undo"
                                icon="pi pi-replay"
                                size="small"
                                severity="danger"
                                outlined
                                :disabled="!canMutate"
                                @click="undoOperation(data)"
                            />
                        </template>
                    </Column>
                </DataTable>
            </template>
        </Card>

        <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
            <template #title>
                <div class="flex flex-col gap-3 px-1 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <h2 class="text-base font-bold text-slate-950 dark:text-white">Rekomendasi gaji berkala</h2>
                        <p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">
                            Karyawan hourly PKWT/PKWTT dengan gaji di bawah rekomendasi.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            label="Export Excel"
                            icon="pi pi-file-excel"
                            severity="secondary"
                            outlined
                            @click="exportRows"
                        />
                        <Button
                            label="+ Rp100.000"
                            icon="pi pi-arrow-up"
                            severity="warn"
                            :disabled="!canMutate || adjustments.data.length === 0"
                            @click="incrementAll"
                        />
                        <Button
                            v-if="canAdjustMinimumSalary"
                            :label="`Sesuaikan minimum (${meta.below_minimum_count})`"
                            icon="pi pi-exclamation-circle"
                            severity="danger"
                            outlined
                            :disabled="!canMutate || meta.below_minimum_count === 0"
                            @click="adjustMinimum"
                        />
                    </div>
                </div>
            </template>
            <template #content>
                <form class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" @submit.prevent="applyFilters">
                    <Select
                        v-model="filterState.tenure"
                        :options="options.tenure_options"
                        option-label="label"
                        option-value="value"
                        placeholder="Lama kerja"
                    />
                    <InputText v-model="filterState.search" placeholder="Cari NIP atau nama" />
                    <Select
                        v-model="filterState.company_id"
                        :options="options.companies"
                        option-label="label"
                        option-value="value"
                        placeholder="Semua company"
                        show-clear
                    />
                    <Select
                        v-model="filterState.directorate_id"
                        :options="options.directorates"
                        option-label="label"
                        option-value="value"
                        placeholder="Semua directorate"
                        show-clear
                    />
                    <Select
                        v-model="filterState.department_id"
                        :options="options.departments"
                        option-label="label"
                        option-value="value"
                        placeholder="Semua department"
                        show-clear
                    />
                    <Select
                        v-model="filterState.jabatan_id"
                        :options="options.jabatans"
                        option-label="label"
                        option-value="value"
                        placeholder="Semua jabatan"
                        show-clear
                    />
                    <div class="flex gap-2">
                        <Button type="submit" label="Terapkan" icon="pi pi-search" class="flex-1" />
                        <Button
                            type="button"
                            label="Reset"
                            icon="pi pi-refresh"
                            severity="secondary"
                            outlined
                            @click="resetFilters"
                        />
                    </div>
                </form>

                <DataTable :value="adjustments.data" scrollable>
                    <template #empty>
                        <EmptyState
                            title="Tidak ada karyawan"
                            description="Tidak ada karyawan yang cocok dengan rekomendasi dan filter saat ini."
                            icon="pi pi-users"
                        />
                    </template>
                    <Column header="Karyawan" frozen style="min-width: 210px">
                        <template #body="{ data }">
                            <p class="font-semibold text-slate-900 dark:text-white">{{ data.name }}</p>
                            <p class="text-xs text-slate-500">{{ data.nip }} · {{ data.status }}</p>
                        </template>
                    </Column>
                    <Column header="Company / Directorate" style="min-width: 210px">
                        <template #body="{ data }">
                            <p>{{ data.company || "-" }}</p>
                            <p class="text-xs text-slate-500">{{ data.directorate || "-" }}</p>
                        </template>
                    </Column>
                    <Column header="Department / Jabatan" style="min-width: 210px">
                        <template #body="{ data }">
                            <p>{{ data.department || "-" }}</p>
                            <p class="text-xs text-slate-500">{{ data.jabatan || "-" }}</p>
                        </template>
                    </Column>
                    <Column header="Bergabung" style="min-width: 145px">
                        <template #body="{ data }">
                            <p>{{ formatDate(data.joined_at) }}</p>
                            <p class="text-xs text-slate-500">{{ data.tenure }}</p>
                        </template>
                    </Column>
                    <Column header="Metode" style="min-width: 95px">
                        <template #body="{ data }">{{ data.payroll_method }}</template>
                    </Column>
                    <Column header="Gaji Pokok" style="min-width: 135px">
                        <template #body="{ data }">{{ money(data.base_salary) }}</template>
                    </Column>
                    <Column header="Rekomendasi" style="min-width: 135px">
                        <template #body="{ data }">
                            <span class="font-semibold text-emerald-700 dark:text-emerald-300">
                                {{ money(data.recommended_salary) }}
                            </span>
                        </template>
                    </Column>
                    <Column header="Aksi" style="width: 90px" align-frozen="right">
                        <template #body="{ data }">
                            <Button
                                icon="pi pi-pencil"
                                text
                                rounded
                                aria-label="Edit gaji"
                                :disabled="!canMutate"
                                @click="openEdit(data)"
                            />
                        </template>
                    </Column>
                </DataTable>

                <div v-if="adjustments.last_page > 1" class="mt-4 flex items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">
                        Halaman {{ adjustments.current_page }} dari {{ adjustments.last_page }}
                    </p>
                    <div class="flex gap-2">
                        <Button
                            label="Sebelumnya"
                            size="small"
                            severity="secondary"
                            outlined
                            :disabled="adjustments.current_page <= 1"
                            @click="goToPage(adjustments.current_page - 1)"
                        />
                        <Button
                            label="Berikutnya"
                            size="small"
                            severity="secondary"
                            outlined
                            :disabled="adjustments.current_page >= adjustments.last_page"
                            @click="goToPage(adjustments.current_page + 1)"
                        />
                    </div>
                </div>
            </template>
        </Card>

        <Dialog
            v-model:visible="editDialogVisible"
            modal
            header="Sesuaikan Gaji"
            class="w-full max-w-lg"
        >
            <form v-if="editingEmployee" class="space-y-4" @submit.prevent="saveSalary">
                <div class="rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-800">
                    <p class="font-semibold text-slate-900 dark:text-white">{{ editingEmployee.name }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ editingEmployee.nip }}</p>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        <div>
                            <p class="text-xs text-slate-400">Gaji saat ini</p>
                            <p class="font-semibold">{{ money(editingEmployee.base_salary) }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-400">Gaji rekomendasi</p>
                            <p class="font-semibold text-emerald-700 dark:text-emerald-300">
                                {{ money(editingEmployee.recommended_salary) }}
                            </p>
                        </div>
                    </div>
                </div>
                <FormField label="Gaji baru" :error="form.errors.new_salary" required>
                    <InputNumber
                        v-model="form.new_salary"
                        mode="currency"
                        currency="IDR"
                        locale="id-ID"
                        :min="0"
                        :max="editingEmployee.recommended_salary"
                        class="w-full"
                        input-class="w-full"
                    />
                </FormField>
                <div class="flex justify-end gap-2">
                    <Button type="button" label="Batal" severity="secondary" text @click="editDialogVisible = false" />
                    <Button type="submit" label="Simpan" icon="pi pi-check" :loading="form.processing" />
                </div>
            </form>
        </Dialog>
    </div>
</template>
