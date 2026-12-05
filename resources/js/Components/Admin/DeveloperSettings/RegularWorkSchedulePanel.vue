<script setup>
import { computed, ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { useConfirm } from "primevue/useconfirm";
import FormField from "@/Components/Admin/FormField.vue";
import EmptyState from "@/Components/Admin/EmptyState.vue";

defineProps({
    schedules: { type: Array, required: true },
    options: { type: Object, required: true },
    scheduleGuide: { type: Object, required: true },
});

const confirm = useConfirm();
const dialogVisible = ref(false);
const editingSchedule = ref(null);
const guideFileInputKey = ref(0);
const guideForm = useForm({
    schedule_file: null,
});
const guideUploadProgress = computed(() => guideForm.progress?.percentage ?? 0);
const form = useForm({
    name: "Jadwal Reguler",
    company_id: null,
    directorate_id: null,
    department_id: null,
    starts_on: "",
    ends_on: null,
    schedule_profile: "general",
    day_type: "sunday_thursday",
    shift: "day",
    check_in: "08:00",
    check_out: "17:00",
    check_out_day_offset: 0,
    standard_work_hours: 8,
    expected_punch_count: 4,
    overtime_starts_at: null,
    overtime_ends_at: null,
    breaks: [],
    notes: "",
});

function openCreate() {
    editingSchedule.value = null;
    form.reset();
    form.clearErrors();
    form.name = "Jadwal Reguler";
    form.company_id = null;
    form.directorate_id = null;
    form.department_id = null;
    form.starts_on = new Date().toISOString().slice(0, 10);
    form.ends_on = null;
    form.schedule_profile = "general";
    form.day_type = "sunday_thursday";
    form.shift = "day";
    form.check_in = "08:00";
    form.check_out = "17:00";
    form.check_out_day_offset = 0;
    form.standard_work_hours = 8;
    form.expected_punch_count = 4;
    form.overtime_starts_at = null;
    form.overtime_ends_at = null;
    form.breaks = [];
    form.notes = "";
    dialogVisible.value = true;
}

function openEdit(schedule) {
    editingSchedule.value = schedule;
    form.clearErrors();
    form.name = schedule.name;
    form.company_id = schedule.company_id;
    form.directorate_id = schedule.directorate_id;
    form.department_id = schedule.department_id;
    form.starts_on = schedule.starts_on;
    form.ends_on = schedule.ends_on;
    form.schedule_profile = schedule.schedule_profile;
    form.day_type = schedule.day_type;
    form.shift = schedule.shift;
    form.check_in = schedule.check_in;
    form.check_out = schedule.check_out;
    form.check_out_day_offset = schedule.check_out_day_offset;
    form.standard_work_hours = schedule.standard_work_hours;
    form.expected_punch_count = schedule.expected_punch_count;
    form.overtime_starts_at = schedule.overtime_starts_at;
    form.overtime_ends_at = schedule.overtime_ends_at;
    form.breaks = (schedule.breaks ?? []).map((item) => ({ ...item }));
    form.notes = schedule.notes ?? "";
    dialogVisible.value = true;
}

function addBreak() {
    form.breaks.push({
        break_out: "11:00",
        break_in: "12:00",
        break_out_day_offset: 0,
        break_in_day_offset: 0,
    });
}

function removeBreak(index) {
    form.breaks.splice(index, 1);
}

function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogVisible.value = false;
        },
    };

    if (editingSchedule.value) {
        form.put(route("admin.developer-settings.regular-work-schedules.update", editingSchedule.value.id), options);

        return;
    }

    form.post(route("admin.developer-settings.regular-work-schedules.store"), options);
}

function removeSchedule(schedule) {
    confirm.require({
        message: `Hapus jadwal reguler ${schedule.name} untuk ${schedule.schedule_profile_label}, ${schedule.day_type_label}, ${schedule.shift_label}?`,
        header: "Hapus jadwal reguler?",
        icon: "pi pi-exclamation-triangle",
        rejectLabel: "Batal",
        acceptLabel: "Hapus",
        rejectClass: "p-button-secondary p-button-outlined",
        acceptClass: "p-button-danger",
        accept: () => router.delete(
            route("admin.developer-settings.regular-work-schedules.destroy", schedule.id),
            { preserveScroll: true },
        ),
    });
}

function downloadScheduleGuide() {
    window.location.assign(route("admin.attendance.schedule-guide.download"));
}

function chooseGuideFile(event) {
    guideForm.schedule_file = event.target.files?.[0] ?? null;
    guideForm.clearErrors();
}

function uploadGuide() {
    guideForm.post(route("admin.developer-settings.regular-work-schedules.import"), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            guideForm.reset();
            guideFileInputKey.value++;
        },
    });
}

function formatDate(value) {
    if (!value) {
        return "Seterusnya";
    }

    const [year, month, day] = value.split("-");

    return `${day}/${month}/${year}`;
}

function breakLabel(schedule) {
    if (!schedule.breaks?.length) {
        return "Tidak ada istirahat";
    }

    return schedule.breaks
        .map((item) => `Shift ${item.sequence}: ${item.break_out}-${item.break_in}`)
        .join("; ");
}
</script>

<template>
    <div>
        <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
            <template #title>
                <div class="flex flex-col gap-3 px-1 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-bold text-slate-950 dark:text-white">Jadwal kerja reguler</h2>
                        <p class="mt-1 max-w-3xl text-xs font-normal leading-5 text-slate-500 dark:text-slate-400">
                            Perubahan reguler disimpan dengan tanggal mulai berlaku. Jadwal Ramadan tetap terpisah dan diprioritaskan saat periodenya aktif.
                        </p>
                    </div>
                    <Button label="Tambah jadwal reguler" icon="pi pi-plus" @click="openCreate" />
                </div>
            </template>
            <template #content>
                <form
                    class="mb-4 rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-4 dark:border-slate-700 dark:bg-slate-950/40"
                    @submit.prevent="uploadGuide"
                >
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Import jadwal reguler dari Excel</h3>
                            <p class="mt-1 max-w-3xl text-xs leading-5 text-slate-500 dark:text-slate-400">
                                Isi tab Jadwal Reguler pada pedoman yang diunduh. Ulangi baris jadwal yang sama untuk menambahkan shift istirahat kedua, ketiga, dan seterusnya.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                label="Download pedoman"
                                icon="pi pi-download"
                                severity="secondary"
                                text
                                :disabled="!scheduleGuide.downloadAvailable"
                                @click="downloadScheduleGuide"
                            />
                            <input
                                :key="guideFileInputKey"
                                type="file"
                                accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                class="block cursor-pointer rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-600 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-slate-800 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-white dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:file:bg-slate-700"
                                @change="chooseGuideFile"
                            />
                            <Button type="submit" label="Upload" icon="pi pi-upload" :loading="guideForm.processing" :disabled="!guideForm.schedule_file" />
                        </div>
                    </div>
                    <p v-if="guideForm.errors.schedule_file" class="mt-2 text-xs font-medium text-red-600">{{ guideForm.errors.schedule_file }}</p>
                    <ProgressBar v-if="guideForm.progress" :value="guideUploadProgress" :show-value="false" class="mt-2 h-2" />
                </form>
                <DataTable :value="schedules" paginator :rows="10" :rows-per-page-options="[10, 25, 50]" scrollable>
                    <template #empty>
                        <EmptyState title="Belum ada jadwal reguler" description="Konfigurasi bawaan tetap dipakai sampai jadwal reguler ditambahkan." icon="pi pi-calendar-clock" />
                    </template>
                    <Column field="name" header="Periode" style="min-width: 190px">
                        <template #body="{ data }">
                            <p class="font-semibold text-slate-900 dark:text-white">{{ data.name }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ formatDate(data.starts_on) }} - {{ formatDate(data.ends_on) }}</p>
                        </template>
                    </Column>
                    <Column field="scope_label" header="Scope" style="min-width: 145px" />
                    <Column field="schedule_profile_label" header="Profile" style="min-width: 135px" />
                    <Column field="day_type_label" header="Hari" style="min-width: 125px" />
                    <Column field="shift_label" header="Shift" style="min-width: 110px" />
                    <Column header="Jam kerja" style="min-width: 150px">
                        <template #body="{ data }">
                            <span class="font-mono">{{ data.check_in }} - {{ data.check_out }}{{ data.check_out_day_offset ? ` +${data.check_out_day_offset}d` : "" }}</span>
                        </template>
                    </Column>
                    <Column header="Istirahat" style="min-width: 260px">
                        <template #body="{ data }">
                            <span class="text-xs leading-5">{{ breakLabel(data) }}</span>
                        </template>
                    </Column>
                    <Column header="Lembur" style="min-width: 145px">
                        <template #body="{ data }">
                            <span class="font-mono text-xs">{{ data.overtime_starts_at || data.overtime_ends_at ? `${data.overtime_starts_at || "-"} - ${data.overtime_ends_at || "-"}` : "-" }}</span>
                        </template>
                    </Column>
                    <Column header="Aksi" style="width: 110px" align-frozen="right">
                        <template #body="{ data }">
                            <div class="flex justify-end gap-1">
                                <Button icon="pi pi-pencil" text rounded severity="secondary" aria-label="Edit jadwal reguler" @click="openEdit(data)" />
                                <Button icon="pi pi-trash" text rounded severity="danger" aria-label="Hapus jadwal reguler" @click="removeSchedule(data)" />
                            </div>
                        </template>
                    </Column>
                </DataTable>
            </template>
        </Card>

        <Dialog v-model:visible="dialogVisible" :header="editingSchedule ? 'Edit jadwal reguler' : 'Tambah jadwal reguler'" modal class="w-full max-w-4xl">
            <form class="space-y-4" @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Nama jadwal" :error="form.errors.name" required>
                        <InputText v-model="form.name" class="w-full" />
                    </FormField>
                    <FormField label="Berlaku untuk company" :error="form.errors.company_id">
                        <Select v-model="form.company_id" :options="options.companies" option-label="label" option-value="value" placeholder="Semua company" filter show-clear class="w-full" />
                    </FormField>
                    <FormField label="Tanggal mulai berlaku" :error="form.errors.starts_on" required>
                        <InputText v-model="form.starts_on" type="date" class="w-full" />
                    </FormField>
                    <FormField label="Tanggal selesai" :error="form.errors.ends_on">
                        <InputText v-model="form.ends_on" type="date" class="w-full" />
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <FormField label="Profile" :error="form.errors.schedule_profile">
                        <Select v-model="form.schedule_profile" :options="options.profiles" option-label="label" option-value="value" placeholder="Semua profile" show-clear class="w-full" />
                    </FormField>
                    <FormField label="Tipe hari" :error="form.errors.day_type" required>
                        <Select v-model="form.day_type" :options="options.dayTypes" option-label="label" option-value="value" class="w-full" />
                    </FormField>
                    <FormField label="Shift kerja" :error="form.errors.shift" required>
                        <Select v-model="form.shift" :options="options.shifts" option-label="label" option-value="value" class="w-full" />
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-4">
                    <FormField label="Jam masuk" :error="form.errors.check_in" required>
                        <InputText v-model="form.check_in" type="time" class="w-full" />
                    </FormField>
                    <FormField label="Jam keluar" :error="form.errors.check_out" required>
                        <InputText v-model="form.check_out" type="time" class="w-full" />
                    </FormField>
                    <FormField label="Akhir shift" :error="form.errors.check_out_day_offset" required>
                        <Select v-model="form.check_out_day_offset" :options="[{ value: 0, label: 'Hari sama' }, { value: 1, label: '+1 hari' }, { value: 2, label: '+2 hari' }]" option-label="label" option-value="value" class="w-full" />
                    </FormField>
                    <FormField label="Jam kerja reguler" :error="form.errors.standard_work_hours" required>
                        <InputNumber v-model="form.standard_work_hours" :min="0.5" :max="24" :step="0.5" :min-fraction-digits="0" :max-fraction-digits="1" class="w-full" input-class="w-full" />
                    </FormField>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <FormField label="Jumlah punch" :error="form.errors.expected_punch_count" required>
                        <InputNumber v-model="form.expected_punch_count" :min="0" :max="6" class="w-full" input-class="w-full" />
                    </FormField>
                    <FormField label="Mulai lembur" :error="form.errors.overtime_starts_at">
                        <InputText v-model="form.overtime_starts_at" type="time" class="w-full" />
                    </FormField>
                    <FormField label="Selesai lembur" :error="form.errors.overtime_ends_at">
                        <InputText v-model="form.overtime_ends_at" type="time" class="w-full" />
                    </FormField>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-slate-900 dark:text-white">Shift istirahat</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Tambahkan dua, tiga, atau lebih shift. Matching memakai first out punch.</p>
                        </div>
                        <Button type="button" label="Tambah istirahat" icon="pi pi-plus" size="small" severity="secondary" outlined @click="addBreak" />
                    </div>
                    <div v-for="(item, index) in form.breaks" :key="index" class="grid gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800 sm:grid-cols-[auto_1fr_1fr_auto]">
                        <span class="self-center text-xs font-semibold text-slate-500">Shift {{ index + 1 }}</span>
                        <FormField :label="`Keluar ${index + 1}`" :error="form.errors[`breaks.${index}.break_out`]">
                            <InputText v-model="item.break_out" type="time" class="w-full" />
                        </FormField>
                        <FormField :label="`Masuk ${index + 1}`" :error="form.errors[`breaks.${index}.break_in`]">
                            <InputText v-model="item.break_in" type="time" class="w-full" />
                        </FormField>
                        <Button type="button" icon="pi pi-trash" text rounded severity="danger" aria-label="Hapus shift istirahat" @click="removeBreak(index)" />
                    </div>
                    <p v-if="form.errors.breaks" class="text-xs font-medium text-red-600">{{ form.errors.breaks }}</p>
                </div>

                <FormField label="Catatan" :error="form.errors.notes">
                    <Textarea v-model="form.notes" rows="3" class="w-full" />
                </FormField>

                <div class="flex justify-end gap-2 pt-2">
                    <Button type="button" label="Batal" severity="secondary" text @click="dialogVisible = false" />
                    <Button type="submit" label="Simpan jadwal" icon="pi pi-check" :loading="form.processing" />
                </div>
            </form>
        </Dialog>
    </div>
</template>
