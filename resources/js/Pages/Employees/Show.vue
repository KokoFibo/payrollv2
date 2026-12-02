<script setup>
import { Head, Link, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import EmployeeFileGallery from "@/Components/Admin/EmployeeFileGallery.vue";
import PageHeader from "@/Components/Admin/PageHeader.vue";

defineProps({
    employee: { type: Object, required: true },
    salaryRestricted: { type: Boolean, default: false },
    files: { type: Array, default: () => [] },
    documentsError: { type: String, default: "" },
});

const page = usePage();
const canMutate = computed(() => (
    Number(page.props.auth?.user?.role) === 8
    || !page.props.auth?.can?.mutationLocked
));

const rupiah = new Intl.NumberFormat("id-ID", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
});

function display(value) {
    return value === null || value === undefined || value === "" ? "-" : value;
}

function money(value) {
    return value === null || value === undefined ? "-" : rupiah.format(value);
}

function date(value) {
    if (!value) {
        return "-";
    }

    const [year, month, day] = value.split("-");

    return `${day}/${month}/${year}`;
}
</script>

<template>
    <Head :title="`Detail ${employee.nama}`" />

    <AdminLayout>
        <div class="space-y-6">
            <PageHeader
                :title="employee.nama"
                :description="`${employee.nip} · ${employee.company || 'Factory'}`"
                eyebrow="Employee profile"
            >
                <template #actions>
                    <Link :href="route('admin.employees.index')">
                        <Button label="Kembali" icon="pi pi-arrow-left" severity="secondary" outlined />
                    </Link>
                    <Link v-if="canMutate" :href="route('admin.employees.edit', { karyawan: employee.uuid })">
                        <Button label="Edit Karyawan" icon="pi pi-pencil" />
                    </Link>
                </template>
            </PageHeader>

            <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(340px,0.65fr)]">
                <div class="space-y-6">
                    <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <template #title>
                            <h2 class="px-1 text-base font-bold text-slate-950 dark:text-white">Data Pribadi</h2>
                        </template>
                        <template #content>
                            <dl class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                                <div><dt class="text-xs text-slate-400">Nama</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.nama) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Email</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.email) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">No. HP</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.hp) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Tempat lahir</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.tempat_lahir) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Tanggal lahir</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ date(employee.tanggal_lahir) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Gender</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.gender) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Agama</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.agama) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Etnis</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.etnis) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Golongan darah</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.golongan_darah) }}</dd></div>
                            </dl>
                        </template>
                    </Card>

                    <Card class="border border-sky-200/80 bg-sky-50/40 dark:border-sky-500/30 dark:bg-sky-500/5">
                        <template #title>
                            <div class="px-1">
                                <h2 class="text-base font-bold text-slate-950 dark:text-white">Pendidikan</h2>
                                <p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">
                                    Riwayat pendidikan terakhir yang tercatat pada profil karyawan.
                                </p>
                            </div>
                        </template>
                        <template #content>
                            <dl class="grid gap-5 sm:grid-cols-3">
                                <div><dt class="text-xs text-slate-400">Pendidikan terakhir</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.pendidikan) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Jurusan</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.jurusan) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Sekolah/Kampus</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.nama_kampus) }}</dd></div>
                            </dl>
                        </template>
                    </Card>

                    <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <template #title>
                            <h2 class="px-1 text-base font-bold text-slate-950 dark:text-white">Identitas & Alamat</h2>
                        </template>
                        <template #content>
                            <dl class="grid gap-5 sm:grid-cols-2">
                                <div><dt class="text-xs text-slate-400">Jenis identitas</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.jenis_identitas) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Nomor identitas</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.no_identitas) }}</dd></div>
                                <div class="sm:col-span-2"><dt class="text-xs text-slate-400">Alamat identitas</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.alamat_identitas) }}</dd></div>
                                <div class="sm:col-span-2"><dt class="text-xs text-slate-400">Alamat tinggal</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.alamat_tinggal_sekarang) }}</dd></div>
                            </dl>
                        </template>
                    </Card>

                    <EmployeeFileGallery
                        :files="files"
                        :error="documentsError"
                    />
                </div>

                <div class="space-y-6">
                    <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <template #title>
                            <h2 class="px-1 text-base font-bold text-slate-950 dark:text-white">Kepegawaian</h2>
                        </template>
                        <template #content>
                            <dl class="space-y-4">
                                <div><dt class="text-xs text-slate-400">NIP</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.nip) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Status</dt><dd class="mt-1"><Tag severity="success">{{ display(employee.status_label) }}</Tag></dd></div>
                                <div><dt class="text-xs text-slate-400">Company</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.company) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Directorate</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.directorate) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Department</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.department) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Jabatan</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.jabatan) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Tanggal bergabung</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ date(employee.tanggal_bergabung) }}</dd></div>
                            </dl>
                        </template>
                    </Card>

                    <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <template #title>
                            <h2 class="px-1 text-base font-bold text-slate-950 dark:text-white">Payroll</h2>
                        </template>
                        <template #content>
                            <dl class="space-y-4">
                                <div><dt class="text-xs text-slate-400">Metode</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.metode_penggajian) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Gaji pokok</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ salaryRestricted ? '••••••' : money(employee.gaji_pokok) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Gaji overtime</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ money(employee.gaji_overtime) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">THR</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ money(employee.thr_amount) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Periode THR</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.thr_period) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Bank</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.nama_bank) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Nomor rekening</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.nomor_rekening) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">NPWP</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.no_npwp) }}</dd></div>
                                <div><dt class="text-xs text-slate-400">PTKP</dt><dd class="mt-1 font-semibold text-slate-900 dark:text-white">{{ display(employee.ptkp) }}</dd></div>
                            </dl>
                        </template>
                    </Card>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
