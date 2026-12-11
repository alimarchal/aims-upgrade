<?php

namespace App\Services;

use App\Models\Patient;
use Illuminate\Support\Facades\DB;

class PatientImportSnapshotRestorer
{
    public function restoreLatest(Patient $patient): bool
    {
        if (auth()->user()->hasRole('Super-Admin')) {
            return false;
        }

        $restored = false;

        DB::transaction(function () use ($patient, &$restored): void {
            $snapshot = DB::table('patients_import')
                ->where('id', $patient->id)
                ->whereNull('deleted_at')
                ->orderByDesc('archived_at')
                ->orderByDesc('import_batch_id')
                ->lockForUpdate()
                ->first();

            if ($snapshot === null) {
                return;
            }

            $batchId = (string) $snapshot->import_batch_id;

            $invoiceSnapshots = DB::table('invoices_improt')
                ->where('patient_id', $patient->id)
                ->where('import_batch_id', $batchId)
                ->lockForUpdate()
                ->get()
                ->all();
            $patientTestSnapshots = DB::table('patient_tests_import')
                ->where('patient_id', $patient->id)
                ->where('import_batch_id', $batchId)
                ->lockForUpdate()
                ->get()
                ->all();

            $this->restoreRows('patients', [$snapshot]);
            $this->restoreRows('invoices', $invoiceSnapshots);
            $this->restoreRows('patient_tests', $patientTestSnapshots);

            DB::table('patients_import')
                ->where('id', $patient->id)
                ->where('import_batch_id', $batchId)
                ->delete();
            DB::table('invoices_improt')
                ->where('patient_id', $patient->id)
                ->where('import_batch_id', $batchId)
                ->delete();
            DB::table('patient_tests_import')
                ->where('patient_id', $patient->id)
                ->where('import_batch_id', $batchId)
                ->delete();

            $restored = true;
        });

        if ($restored) {
            $patient->refresh();
        }

        return $restored;
    }

    /**
     * @param  array<int, object>  $archivedRows
     */
    private function restoreRows(string $table, array $archivedRows): void
    {
        foreach ($archivedRows as $archivedRow) {
            $record = (array) $archivedRow;
            unset($record['import_batch_id'], $record['archived_at']);

            $recordId = $record['id'];
            $existingRecord = DB::table($table)
                ->where('id', $recordId)
                ->lockForUpdate()
                ->exists();

            if ($existingRecord) {
                unset($record['id']);
                DB::table($table)->where('id', $recordId)->update($record);
            } else {
                DB::table($table)->insert($record);
            }
        }
    }
}
