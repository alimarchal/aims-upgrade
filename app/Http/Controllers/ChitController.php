<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreChitRequest;
use App\Http\Requests\UpdateChitRequest;
use App\Models\Chit;
use App\Models\Department;
use App\Models\FeeType;
use App\Models\Patient;
use App\Services\PatientImportSnapshotReader;
use App\Services\PatientImportSnapshotRestorer;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class ChitController extends Controller
{
    public function issued_chits(Patient $patient)
    {
        return view('chit.issued_chits', compact('patient'));
    }

    public function issued_invoices(Patient $patient, PatientImportSnapshotReader $snapshotReader)
    {
        $patient = $snapshotReader->patient($patient);
        $patient->setRelation('invoices', $snapshotReader->invoicesForPatient($patient));

        return view('invoices.issued_invoices', compact('patient'));
    }

    public function issue_new_chit(Patient $patient, PatientImportSnapshotRestorer $snapshotRestorer): View
    {
        $snapshotRestorer->restoreLatest($patient);

        return view('chit.issue_new_chit', compact('patient'));
    }

    public function issue_new_chit_store(Request $request, Patient $patient)
    {
        // Without "edit patient entitlement" the chit takes the entitlement from the patient record,
        // whatever was posted. Only a Sehat Sahulat patient's visit / patient IDs come from the form.
        $entitlementIsLocked = $request->user()->cannot('edit patient entitlement');

        if ($entitlementIsLocked) {
            $isSehatSahulatPatient = $patient->government_department_id == 95;

            $request->merge([
                'government_non_gov' => $patient->government_non_gov,
                'government_department_id' => $patient->government_department_id,
                'government_card_no' => $patient->government_card_no,
                'designation' => $patient->designation,
                'sehat_sahulat_visit_no' => $isSehatSahulatPatient ? $request->input('sehat_sahulat_visit_no') : null,
                'sehat_sahulat_patient_id' => $isSehatSahulatPatient ? $request->input('sehat_sahulat_patient_id') : null,
            ]);
        }

        $request->validate([
            'ipd_opd' => 'required',
            'department_id' => 'required|exists:departments,id',
            // When locked the values come from the patient record, which the user cannot fix here,
            // so the department / card no / designation checks only apply to users who may change them.
            'government_department_id' => $entitlementIsLocked
                ? 'nullable'
                : 'required_with:government_card_no,designation,sehat_sahulat_visit_no,sehat_sahulat_patient_id',
            'government_card_no' => [
                'nullable',
                function ($attribute, $value, $fail) use ($request, $entitlementIsLocked) {
                    if (! $entitlementIsLocked && $request->government_department_id && $request->government_department_id != 95 && empty($value)) {
                        $fail('The government card no field is required.');
                    }
                },
            ],
            'designation' => [
                'nullable',
                function ($attribute, $value, $fail) use ($request, $entitlementIsLocked) {
                    if (! $entitlementIsLocked && $request->government_department_id && $request->government_department_id != 95 && empty($value)) {
                        $fail('The designation field is required.');
                    }
                },
            ],
            'sehat_sahulat_visit_no' => [
                'nullable',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->government_department_id == 95 && empty($value)) {
                        $fail('The Visit ID is required for Sehat Sahulat Program.');
                    }
                },
            ],
            'sehat_sahulat_patient_id' => [
                'nullable',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->government_department_id == 95 && empty($value)) {
                        $fail('The Patient ID is required for Sehat Sahulat Program.');
                    }
                },
            ],
        ]);

        // login user id capture
        $request->merge(['user_id' => auth()->user()->id]);
        $count_chit_of_today = Chit::where('department_id', $request->department_id)->where('issued_date', '>=', Carbon::today())->count();
        $count_chit_of_today_limit = Department::where('id', $request->department_id)->first()->daily_patient_limit;
        $count_chit_of_today++;
        $chit = null;
        // 46 >= 51
        if ($count_chit_of_today_limit <= $count_chit_of_today) {
            return to_route('patient.create')->with('error', 'OPD today\'s limit has been reached to maximum limit of '.$count_chit_of_today_limit.' as assigned by OPD.');
        }

        DB::beginTransaction();

        try {
            $amount = 0;
            $fee_type_id = null;
            $ipd_opd = $request->ipd_opd;
            $amount_hif = 0;
            $govt_amount = 0;
            $actual_amount = 0;

            // Get department name for dynamic fee lookup
            $department = Department::find($request->department_id);
            $emergencyOpdFeeType = FeeType::where('fee_category_id', 13)
                ->where('type', 'Emergency Chit')
                ->first();

            if ($request->input('government_department_id') && $request->boolean('government_non_gov')) {
                $amount = 0.00;
                $amount_hif = 0.00;
                $govt_amount = 0.00;
                if ($department && $department->name === 'OPD Emergency' && $emergencyOpdFeeType) {
                    $fee_type_id = $emergencyOpdFeeType->id;
                } elseif ($request->department_id == 7) {
                    $fee_type_id = 108;
                } elseif ($request->department_id == 23) {
                    $fee_type_id = 270;
                } elseif ($request->department_id == 1) {
                    $fee_type_id = 1;
                } elseif ($request->department_id == 16) {
                    $feeType = FeeType::find(107);
                    if (! $feeType) {
                        throw new \RuntimeException('Chit Fee is not configured.');
                    }

                    $fee_type_id = $feeType->id;
                } else {
                    // Dynamic lookup for specialist departments by name
                    $feeType = FeeType::where('type', $department->name)->first();
                    if ($feeType) {
                        $fee_type_id = $feeType->id;
                    } else {
                        $fee_type_id = 107;
                    }
                }

                // For SSP (Sehat Sahulat Program), store the actual fee for insurance claim tracking
                if ($request->government_department_id == 95) {
                    $sspFeeType = FeeType::find($fee_type_id);
                    if ($sspFeeType) {
                        $actual_amount = $sspFeeType->amount;
                    }
                }
            } else {
                if ($department && $department->name === 'OPD Emergency' && $emergencyOpdFeeType) {
                    $amount = $emergencyOpdFeeType->amount;
                    $amount_hif = $emergencyOpdFeeType->hif;
                    $fee_type_id = $emergencyOpdFeeType->id;
                    $govt_amount = $amount - $amount_hif;
                } elseif ($request->department_id == 7) {
                    $feeType = FeeType::find(108);
                    if (! $feeType) {
                        throw new \RuntimeException('Screening OPD Female fee is not configured.');
                    }

                    $amount = $feeType->amount;
                    $amount_hif = $feeType->hif;
                    $fee_type_id = $feeType->id;
                    $govt_amount = $amount - $amount_hif;
                } elseif ($request->department_id == 23) {
                    $feeType = FeeType::find(270);
                    if (! $feeType) {
                        throw new \RuntimeException('Screening OPD Male fee is not configured.');
                    }

                    $amount = $feeType->amount;
                    $amount_hif = $feeType->hif;
                    $fee_type_id = $feeType->id;
                    $govt_amount = $amount - $amount_hif;
                } elseif ($request->department_id == 1) {
                    // For emergency
                    $feeType = FeeType::find(1);
                    if (! $feeType) {
                        throw new \RuntimeException('Emergency fee is not configured.');
                    }

                    $amount = $feeType->amount;
                    $amount_hif = $feeType->hif;
                    $fee_type_id = $feeType->id;
                    $govt_amount = $amount - $amount_hif;
                } elseif ($request->department_id == 16) {
                    // For Cardiology
                    $feeType = FeeType::find(107);
                    if (! $feeType) {
                        throw new \RuntimeException('Chit Fee is not configured.');
                    }

                    $amount = $feeType->amount;
                    $amount_hif = $feeType->hif;
                    $fee_type_id = $feeType->id;
                    $govt_amount = $amount - $amount_hif;
                } else {
                    // Dynamic lookup for specialist departments by name
                    $feeType = FeeType::where('type', $department->name)->first();
                    if ($feeType) {
                        $fee_type_id = $feeType->id;
                        $amount = $feeType->amount;
                        $amount_hif = $feeType->hif;
                        $govt_amount = $amount - $amount_hif;
                    } else {
                        $fee_type_id = 107;
                        $fallbackFeeType = FeeType::find(107);
                        if (! $fallbackFeeType) {
                            throw new \RuntimeException('Default chit fee is not configured.');
                        }

                        $amount = $fallbackFeeType->amount;
                        $amount_hif = $fallbackFeeType->hif;
                        $govt_amount = $amount - $amount_hif;
                    }
                }
            }
            $ipd_opd = (int) $request->input('ipd_opd');

            // Update patient details if Sehat Sahulat fields are present.
            // Without "edit patient entitlement" a chit may only refresh the Sehat Sahulat IDs
            // of a patient who is already Sehat Sahulat, never make a patient entitled.
            $isAlreadySehatSahulatPatient = $patient->government_non_gov && $patient->government_department_id == 95;

            if ($request->government_department_id == 95
                && ($request->user()->can('edit patient entitlement') || $isAlreadySehatSahulatPatient)) {
                $patient->update([
                    'sehat_sahulat_visit_no' => $request->sehat_sahulat_visit_no,
                    'sehat_sahulat_patient_id' => $request->sehat_sahulat_patient_id,
                    'government_department_id' => 95,
                    'government_non_gov' => 1,
                ]);
            }

            // this is for opd and ipd
            $chit = Chit::create([
                'user_id' => $request->user_id,
                'department_id' => $request->department_id,
                'patient_id' => $patient->id,
                'address' => $patient->address,
                'government_non_gov' => $request->government_non_gov,
                'government_department_id' => $request->government_department_id,
                'government_card_no' => $request->government_card_no,
                'designation' => $request->designation,
                'fee_type_id' => $fee_type_id,
                'issued_date' => now(),
                'amount' => $amount,
                'amount_hif' => $amount_hif,
                'govt_amount' => $govt_amount,
                'ipd_opd' => $ipd_opd,
                'payment_status' => 1,
                'sehat_sahulat_visit_no' => $request->sehat_sahulat_visit_no,
                'actual_amount' => $actual_amount,
            ]);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Issue Chit Error: '.$e->getMessage());

            return back()->withInput()->with('error', 'Chit issue nahi ho saka: '.$e->getMessage());
        }

        return to_route('chit.print', [$patient->id, $chit->id]);
    }

    /**
     * Display a listing of the resource.
     */
    public function today()
    {
        $user = \Auth::user();
        $issued_chits = null;
        if ($user->hasRole('Front Desk/Receptionist')) {
            $issued_chits = QueryBuilder::for(Chit::class)
                ->allowedFilters(['patient_id', 'fee_type_id', 'government_department_id', 'issued_date', 'ipd_opd', 'government_card_no', AllowedFilter::exact('government_non_gov'), AllowedFilter::exact('id'), AllowedFilter::exact('department_id')])
                ->where('user_id', $user->id)->whereDate('issued_date', Carbon::today())
                //                ->where('user_id', $user->id)->where('ipd_opd', 1)->whereDate('issued_date', Carbon::today())
//                ->orderByDesc('created_at') // Corrected 'DSEC' to 'DESC'
                ->paginate(500);
        } elseif ($user->hasRole(['Administrator', 'Super-Admin']) || $user->can('view admin dashboard')) {
            $issued_chits = QueryBuilder::for(Chit::class)
                ->allowedFilters(['patient_id', 'fee_type_id', 'government_department_id', 'issued_date', 'ipd_opd', 'government_card_no', AllowedFilter::exact('government_non_gov'), AllowedFilter::exact('id'), AllowedFilter::exact('department_id')])
                ->whereDate('issued_date', Carbon::today())
                //                ->orderByDesc('created_at') // Corrected 'DSEC' to 'DESC'
                ->paginate(1000);
        }

        return view('chit.today', compact('issued_chits'));
    }

    public function issued(Request $request)
    {
        $start_date = Carbon::parse($request->start_date)->format('Y-m-d');
        $end_date = Carbon::parse($request->end_date)->format('Y-m-d');

        $date_start_at = $start_date.' 00:00:00';
        $date_end_at = $end_date.' 23:59:59';

        $user = \Auth::user();
        $issued_chits = null;

        $allowedFilters = [
            AllowedFilter::exact('department_id'),
            AllowedFilter::exact('patient_id'),
            AllowedFilter::exact('fee_type_id'),
            AllowedFilter::exact('government_department_id'),
            AllowedFilter::exact('government_non_gov'),
            AllowedFilter::exact('government_card_no'),
            AllowedFilter::exact('patient.sex'),
            AllowedFilter::exact('user_id'),
            'government_department_id',
            'issued_date',
        ];

        if ($user->hasRole('Front Desk/Receptionist')) {
            $issued_chits = QueryBuilder::for(Chit::class)->with('user', 'patient', 'department')
                ->allowedFilters($allowedFilters)
                ->where('user_id', $user->id)
                ->whereBetween('created_at', [$date_start_at, $date_end_at])
                ->orderBy('created_at')
                ->paginate(100000)->withQueryString();
        } elseif ($user->hasRole(['Administrator', 'Super-Admin']) || $user->can('view admin dashboard')) {
            $issued_chits = QueryBuilder::for(Chit::class)->with('user', 'patient', 'department')
                ->allowedFilters($allowedFilters)
                ->whereBetween('created_at', [$date_start_at, $date_end_at])
                ->orderBy('created_at')
                ->paginate(100000)->withQueryString();
        }

        return view('chit.issued', compact('issued_chits'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreChitRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Chit $chit)
    {
        //
    }

    public function print(Patient $patient, Chit $chit)
    {
        $date_of_day = Carbon::parse($chit->issued_date)->format('Y-m-d');

        $result = DB::table('chits')
            ->where('department_id', $chit->department_id)
            ->whereDate('issued_date', $date_of_day)
            ->orderByDesc('issued_date')
            ->select('*', DB::raw('ROW_NUMBER() OVER (ORDER BY created_at) AS count_no'))
            ->get();

        $chitNumber = $result->where('id', $chit->id)->first()->count_no;

        return view('chit.print', compact('chit', 'patient', 'chitNumber'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Chit $chit)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateChitRequest $request, Chit $chit)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Chit $chit)
    {
        //
    }
}
