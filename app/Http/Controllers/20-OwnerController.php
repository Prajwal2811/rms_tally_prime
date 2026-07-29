<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Models\Owner;
use App\Models\VoucherMapping;
use App\Models\Accountant;
use App\Models\Collector;
use App\Models\LedgerCollector;
use Illuminate\Support\Facades\Hash;
use App\Services\TallyService;
use Illuminate\Support\Facades\Auth;

class OwnerController extends Controller
{
    public function subscription()
    {
        return view('owner.subscription');
    }

    public function subscribe(Request $request)
    {
        $owner = auth('owner')->user();

        $owner->update([
            'is_subscribed' => "true"
        ]);

        return redirect()->route('owner.tally.dashboard')
            ->with('success', 'Subscription activated successfully.');
    }

    // Register form submit
    public function registerOwner(Request $request)
    {
        $request->validate([
            'owner_name' => 'required',
            'email' => 'required|email|unique:rms_owners,email',
            'phone' => 'nullable',
            'business_name' => 'required',
            'business_type' => 'required',
            'address' => 'nullable',
            'password' => 'required|min:6|confirmed',
        ]);

        Owner::create([
            'owner_name' => $request->owner_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'business_name' => $request->business_name,
            'business_type' => $request->business_type,
            'address' => $request->address,
            'password' => Hash::make($request->password),
            'status' => 'active',
            'is_subscribed' => "false",
            'subscription_expiry' => null,
        ]);

        return redirect()->route('owner.login')->with('success', 'Registration completed successfully. Please login.');
    }


    public function authenticate(Request $request)
    {
        $this->validate($request, [
            'email' => 'required|email',
            'password' => 'required'
        ]);

        $credentials = [
            'email' => $request->email,
            'password' => $request->password,
            'status' => 'active'
        ];

        if (Auth::guard('owner')->attempt($credentials, $request->get('remember'))) {

            $owner = Auth::guard('owner')->user();

            Log::info('Owner login successful', [
                'email' => $owner->email,
                'name' => $owner->owner_name,
                'time' => now()
            ]);

            // Subscription Check
            if ($owner->is_subscribed !== 'true') {

                return redirect()->route('owner.subscription')
                    ->with('error', 'Please buy a subscription plan first.');
            }

            return redirect()->route('owner.tally.dashboard');

        } else {

            Log::warning('Owner login failed', [
                'email' => $request->email,
                'time' => now()
            ]);

            session()->flash('error', 'Either Email/Password is incorrect');

            return back()->withInput($request->only('email'));
        }
    }



    public function signOut()
    {
        // Capture owner info before logout
        $owner = Auth::guard('owner')->user();

        if ($owner) {
            Log::info('Owner logged out', [
                'email' => $owner->email,
                'name' => $owner->owner_name,
                'time' => now()
            ]);
        }

        Auth::guard('owner')->logout(); // Logs out the owner user
        session()->flash('success', 'You have been logged out successfully.');

        return redirect()->route('owner.login'); // Redirect to named route
    }

    public function dashboard()
    {
        return view('owner.dashboard');

    }


    public function accountants()
    {
        $accountants = Accountant::all();
        return view('owner.accountant.accountants-list', compact('accountants'));

    }

    public function changeStatus(Request $request)
    {
        $accountant = Accountant::findOrFail($request->id);

        $accountant->status = $accountant->status == 'active'
            ? 'inactive'
            : 'active';

        $accountant->save();

        return redirect()->route('owner.accountants.index')->with('success', 'Accountant status updated successfully!');
    }

    public function createAccountant()
    {
        return view('owner.accountant.accountant-create');

    }


    public function storeAccountant(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:rms_accountants,email',
            'phone' => 'required|min:10|max:15',
            'address' => 'required',
            'password' => 'required|min:6|confirmed',
        ]);


        $accountant = Accountant::create([
            'owner_id' => auth('owner')->user()->id,
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->address,
            'password' => Hash::make($request->password),
            'pass' => $request->password,
            'status' => 'active',
        ]);


        return redirect()->route('owner.accountants.index')->with('success', 'Accountant created successfully!');

    }


    public function editAccountant($id)
    {
        $accountant = Accountant::find($id);
        return view('owner.accountant.accountant-edit', compact('accountant'));

    }



    public function updateAccountant(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:rms_accountants,email,' . $id,
            'phone' => 'required|digits:10|unique:rms_accountants,phone,' . $id,
            'address' => 'required|string|max:255',
        ]);


        $accountant = Accountant::findOrFail($id);

        $accountant->update([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->address,
        ]);

        return redirect()->route('owner.accountants.index')->with('success', 'Accountant updated successfully!');
    }


    public function collectors()
    {
        $collectors = Collector::select('rms_accountants.*', 'rms_collectors.*', 'rms_accountants.name as accountant_name')
            ->from('rms_collectors')
            ->leftJoin('rms_accountants', 'rms_collectors.accountant_id', '=', 'rms_accountants.id')
            ->get();
        // echo "<pre>"; print_r($collectors); die;
        return view('owner.collectors.collectors-list', compact('collectors'));

    }

    public function createCollector()
    {
        return view('owner.collectors.collector-create');

    }


    public function storeCollector(Request $request)
    {
        $request->validate([
            'accountant_id' => 'required|exists:rms_accountants,id',
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:rms_collectors,email',
            'phone' => 'required|min:10|max:15|unique:rms_collectors,phone',
            'address' => 'required',
            'password' => 'required|min:6|confirmed',
        ]);

        Collector::create([
            'accountant_id' => $request->accountant_id,
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->address,
            'password' => Hash::make($request->password),
            'pass' => $request->password,
            'status' => 'active',
        ]);

        return redirect()
            ->route('owner.collectors.index')
            ->with('success', 'Collector created successfully!');
    }


    public function assignAccountant(Request $request)
    {

        $request->validate([
            'accountant_id' => 'required|exists:rms_accountants,id',
            'collector_ids' => 'required|string',
        ]);

        $collectorIds = explode(',', $request->collector_ids);

        Collector::whereIn('id', $collectorIds)->update([
            'accountant_id' => $request->accountant_id,
        ]);

        return redirect()->back()->with('success', 'Accountant assigned successfully.');
    }

    public function changeStatusCollector(Request $request)
    {
        $collector = Collector::findOrFail($request->id);

        $collector->status = $collector->status == 'active'
            ? 'inactive'
            : 'active';

        $collector->save();

        return redirect()->route('owner.collectors.index')->with('success', 'Collector status updated successfully!');
    }


    public function editCollector($id)
    {
        $collector = Collector::find($id);
        return view('owner.collectors.collector-edit', compact('collector'));

    }


    public function updateCollector(Request $request, $id)
    {
        $request->validate([
            'accountant_id' => 'required|exists:rms_accountants,id',
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:rms_collectors,email,' . $id,
            'phone' => 'required|digits:10|unique:rms_collectors,phone,' . $id,
            'address' => 'required|string|max:255',
        ]);


        $collector = Collector::findOrFail($id);

        $collector->update([
            'accountant_id' => $request->accountant_id,
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->address,
        ]);

        return redirect()->route('owner.collectors.index')->with('success', 'Collector updated successfully!');
    }







    protected TallyService $tally;

    public function __construct(TallyService $tally)
    {
        $this->tally = $tally;
    }


    public function company()
    {
        // echo "done"; die;
        try {

            $xml = $this->tally->getCompanies();

            $xmlObj = simplexml_load_string($xml);

            if ($xmlObj) {
                $tallyConnected = true;
            }


            $companies = [];

            if ($xmlObj) {

                // XML structure ke hisab se adjust karna padega
                $nodes = $xmlObj->xpath("//*[local-name()='COMPANY']");

                if ($nodes) {

                    foreach ($nodes as $company) {

                        $companies[] = [
                            'name' => (string) ($company['NAME'] ?? $company->NAME)
                        ];
                    }
                }
            }

            return view(
                'owner.tally.index',
                compact('companies', 'xml', 'tallyConnected')
            );

        } catch (\Exception $e) {

            return view('owner.tally.index', [
                'companies' => [],
                'tallyConnected' => false,
                'error' => $e->getMessage()
            ]);
        }
    }



    public function syncAll()
    {
        try {
            // Tally se data fetch
            $companies = $this->tally->getCompanies();

            session([
                'last_sync' => now()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Tally Sync Completed',
                'data' => [
                    'companies' => $companies,
                ]
            ]);

        } catch (\Exception $e) {

            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function companyDetails($company)
    {
        $company = urldecode($company);

        return view(
            'owner.tally.company-details',
            compact('company')
        );
    }



    public function companyLedgers($company)
    {
        try {

            $company = urldecode($company);

            $xml = $this->tally->getLedgers($company);

            // Remove invalid XML entities like &#4;
            $xml = preg_replace('/&#x?0*4;?/i', '', $xml);
            $xml = preg_replace('/&#[0-8];|&#1[0-9];|&#2[0-9];|&#3[0-1];/', '', $xml);

            // Remove control characters
            $xml = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xml);

            libxml_use_internal_errors(true);

            $xmlObj = simplexml_load_string($xml);

            if ($xmlObj === false) {
                foreach (libxml_get_errors() as $error) {
                    dump($error->message);
                }
            }

            $xmlObj = simplexml_load_string($xml);

            $ledgers = [];

            if ($xmlObj) {

                $nodes = $xmlObj->xpath("//*[local-name()='LEDGER']");

                if ($nodes) {

                    foreach ($nodes as $ledger) {

                        $name = (string) ($ledger['NAME'] ?? '');
                        $under = (string) ($ledger->PARENT ?? '');

                        // Sirf Sundry Debtors aur Sundry Creditors
                        if (
                            in_array(
                                trim($under),
                                ['Sundry Debtors', 'Sundry Creditors']
                            )
                        ) {
                            $ledgers[] = [
                                'name' => $name,
                                'under' => $under,
                            ];
                        }
                    }
                }
            }

            return view(
                'owner.tally.ledgers',
                compact('company', 'ledgers')
            );

        } catch (\Exception $e) {
            dd($e->getMessage());
        }
    }



    public function ledgerVouchers(Request $request, $company, $ledger, $under = null)
    {
        $fy = $request->get('fy', 'current');
        $openingOutstanding = 0;

        $currentYear = now()->month >= 4
            ? now()->year
            : now()->year - 1;

        $currentFrom = $currentYear."0401";
        $currentTo   = ($currentYear+1)."0331";

        $lastFrom = ($currentYear-1)."0401";
        $lastTo   = $currentYear."0331";

        $prevFrom = ($currentYear-2)."0401";
        $prevTo   = ($currentYear-1)."0331";

        if ($fy == "current") {

            // Ledger Balance (Current FY)
            $balanceFrom = $currentFrom;
            $balanceTo   = $currentTo;

            // Table Data (Current FY)
            $voucherFrom = $currentFrom;
            $voucherTo   = $currentTo;

            // FIFO Outstanding (Previous FY)
            $fifoFrom = $lastFrom;
            $fifoTo   = $lastTo;

        } else {

            // Ledger Balance (Last FY)
            $balanceFrom = $lastFrom;
            $balanceTo   = $lastTo;

            // Table Data (Last FY)
            $voucherFrom = $lastFrom;
            $voucherTo   = $lastTo;

            // FIFO Outstanding (Previous to Last FY)
            $fifoFrom = $prevFrom;
            $fifoTo   = $prevTo;
        }
        $under = urldecode($under);
        try {
            $voucherMappings = VoucherMapping::where('company', $company)
                ->pluck('mapped_to', 'voucher_type')
                ->toArray();

            $company = urldecode($company);
            $ledger = urldecode($ledger);

            // Voucher list (Current FY ya Last FY)
            // FIFO Outstanding (Previous FY)
            $fifoXml = $this->tally->getLedgerVouchers(
                $company,
                $ledger,
                $fifoFrom,
                $fifoTo
            );

            // Current FY / Last FY vouchers
            $voucherXml = $this->tally->getLedgerVouchers(
                $company,
                $ledger,
                $voucherFrom,
                $voucherTo
            );

            
            $balanceXml = $this->tally->getLedgerDetails(
                $company,
                $ledger,
                $balanceFrom,
                $balanceTo
            );

            $balanceXml = preg_replace('/&#(?:0*4);?/i', '', $balanceXml);
            $balanceXml = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $balanceXml);

            $balanceObj = simplexml_load_string($balanceXml);

            $parseVoucherXml = function($xml) use ($ledger, $voucherMappings) {

            $xml = preg_replace('/&#(?:0*4);?/i', '', $xml);
            $xml = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xml);

            $xmlObj = simplexml_load_string($xml);

            if (!$xmlObj) {
                return [];
            }

            $vouchers = [];
            $nodes = $xmlObj->xpath("//*[local-name()='VOUCHER']");

            // YAHI TUMHARA FOREACH WAALA CODE AAYEGA

            usort($vouchers,function($a,$b){

                if($a['date']==$b['date']){
                    return $a['master_id'] <=> $b['master_id'];
                }

                return strcmp($a['date'],$b['date']);

            });

            return $vouchers;
        };


            $fifoVouchers = $parseVoucherXml($fifoXml);

            $voucherVouchers = $parseVoucherXml($voucherXml);

            $allVouchers = $voucherVouchers;

            $vouchers = $voucherVouchers;

            // Table / Current FY vouchers
            $balanceVouchers = $vouchers;

            // Yehi vouchers table aur summary ke liye use honge
            $allVouchers = $balanceVouchers;

            // Opening / Closing Balance
            $balanceXml = $this->tally->getLedgerDetails(
                $company,
                $ledger,
                $balanceFrom,
                $balanceTo
            );

            // dd($balanceXml);
            $balanceObj = simplexml_load_string($balanceXml);

            $openingBalance = 0;
            $closingBalance = 0;
            $debitBalance   = 0;
            $creditBalance  = 0;
            $currentTotal   = 0;

            $balanceObj = simplexml_load_string($balanceXml);


           if ($balanceObj !== false) {

                if (isset($balanceObj->BODY->DATA->COLLECTION->LEDGER)) {

                    $ledgerData = $balanceObj->BODY->DATA->COLLECTION->LEDGER;

                    $openingBalance = isset($ledgerData->OPENINGBALANCE)
                        ? abs((float)$ledgerData->OPENINGBALANCE)
                        : 0;

                    $totalDebit = collect($voucherVouchers)->sum(function ($voucher) {
                        return abs($voucher['debit'] ?? 0);
                    });

                    $totalCredit = collect($voucherVouchers)->sum(function ($voucher) {
                        return abs($voucher['credit'] ?? 0);
                    });

                    $closingBalance = $openingBalance + $totalDebit - $totalCredit;

                    $debitBalance = abs((float)($ledgerData->DEBITBALANCE ?? 0));

                    $creditBalance = abs((float)($ledgerData->CREDITBALANCE ?? 0));

                    $currentTotal = abs($closingBalance - $openingBalance);

                     
                }
            }

            

            // Summary
            $salesVouchers = collect($voucherVouchers)
                ->filter(function ($item) {
                    return strtolower(trim($item['mapped_type'])) === 'sales';
                })
                ->sortByDesc('date')
                ->values()
                ->toArray();

            $receiptVouchers = collect($voucherVouchers)
                ->filter(function ($item) {
                    return strtolower(trim($item['mapped_type'])) === 'receipt';
                })
                ->sortByDesc('date')
                ->values()
                ->toArray();

            $journalVouchers = collect($voucherVouchers)
                ->filter(function ($item) {
                    return !in_array(
                        strtolower(trim($item['mapped_type'])),
                        [
                            'sales',
                            'receipt',
                            'purchase',
                            'payment'
                        ]
                    );

                })
                ->sortByDesc('date')
                ->values()
                ->toArray();

            $summary = [
                'sale' => 0,
                'receipts' => 0,
                'pending' => 0,
            ];

            if ($fy == 'current') {

                if ($under == "Sundry Debtors") {

                    $primaryVouchers = collect($voucherVouchers)
                        ->where('mapped_type', 'Sales')
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $secondaryVouchers = collect($voucherVouchers)
                        ->filter(fn($v)=>$v['credit']>0)
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $journalVouchers = collect($voucherVouchers)
                        ->filter(function($v){

                            return strtolower($v['mapped_type'])!='sales'
                                && $v['debit']>0;

                        })
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();


                    // Opening Outstanding = Previous FY FIFO

                    $fifoPrimaryVouchers = collect($fifoVouchers)
                        ->where('mapped_type','Sales')
                        ->values()
                        ->toArray();

                    $fifoSecondaryVouchers = collect($fifoVouchers)
                        ->filter(fn($v)=>$v['credit']>0)
                        ->values()
                        ->toArray();

                    $fifoJournalVouchers = collect($fifoVouchers)
                        ->filter(function($v){
                            return strtolower($v['mapped_type'])!='sales'
                                && $v['debit']>0;
                        })
                        ->values()
                        ->toArray();

                    $others = collect($fifoJournalVouchers)
                        ->sortBy('date')
                        ->map(function($v){
                            $v['pending']=$v['debit'];
                            return $v;
                        })
                        ->values()
                        ->toArray();

                    $sales = collect($fifoPrimaryVouchers)
                        ->sortBy('date')
                        ->map(function($v){
                            $v['pending']=$v['debit'];
                            return $v;
                        })
                        ->values()
                        ->toArray();

                    $receipts = collect($fifoSecondaryVouchers)
                        ->sortBy('date')
                        ->values()
                        ->toArray();

                    foreach ($receipts as $receipt) {

                        $amount = $receipt['credit'];

                        foreach ($others as $k=>$other) {

                            if($amount<=0) break;

                            if($other['pending']<=0) continue;

                            $adjust=min($amount,$other['pending']);

                            $others[$k]['pending']-=$adjust;

                            $amount-=$adjust;
                        }

                        foreach ($sales as $k=>$sale) {

                            if($amount<=0) break;

                            if($sale['pending']<=0) continue;

                            $adjust=min($amount,$sale['pending']);

                            $sales[$k]['pending']-=$adjust;

                            $amount-=$adjust;
                        }
                    }

                    $openingOutstanding =
                        array_sum(array_column($others,'pending'))
                        + array_sum(array_column($sales,'pending'));

                        $totalSales    = collect($primaryVouchers)->sum('debit');
                        $totalOthers   = collect($journalVouchers)->sum('debit');
                        $totalReceipts = collect($secondaryVouchers)->sum('credit');

                        $totalDebit = $totalSales + $totalOthers;

                        $summary = [
                            'sale'      => $totalDebit,
                            'receipts'  => $totalReceipts,
                            'pending'   => $openingOutstanding,
                        ];

                        $primaryLabel = 'Total Debit';
                        $secondaryLabel = 'Total Credit';

                }

                

                elseif($under=="Sundry Creditors"){

                    $primaryVouchers = collect($voucherVouchers)
                        ->where('mapped_type','Purchase')
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $secondaryVouchers = collect($voucherVouchers)
                        ->filter(fn($v)=>$v['debit']>0)
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $journalVouchers = collect($voucherVouchers)
                        ->filter(function($v){

                            return strtolower($v['mapped_type'])!='purchase'
                                && $v['credit']>0;

                        })
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();


                    $fifoPrimaryVouchers = collect($fifoVouchers)
                        ->where('mapped_type', 'Purchase')
                        ->values()
                        ->toArray();

                    $fifoSecondaryVouchers = collect($fifoVouchers)
                        ->filter(fn($v) => $v['debit'] > 0)
                        ->values()
                        ->toArray();

                    $fifoJournalVouchers = collect($fifoVouchers)
                        ->filter(function ($v) {
                            return strtolower($v['mapped_type']) != 'purchase'
                                && $v['credit'] > 0;
                        })
                        ->values()
                        ->toArray();

                    $others = collect($fifoJournalVouchers)
                        ->sortBy('date')
                        ->map(function ($v) {
                            $v['pending'] = $v['credit'];
                            return $v;
                        })
                        ->values()
                        ->toArray();

                    $purchases = collect($fifoPrimaryVouchers)
                        ->sortBy('date')
                        ->map(function ($v) {
                            $v['pending'] = $v['credit'];
                            return $v;
                        })
                        ->values()
                        ->toArray();

                    $payments = collect($fifoSecondaryVouchers)
                        ->sortBy('date')
                        ->values()
                        ->toArray();

                    foreach ($payments as $payment) {

                        $amount = $payment['debit'];

                        foreach ($others as $k => $other) {

                            if ($amount <= 0) break;
                            if ($other['pending'] <= 0) continue;

                            $adjust = min($amount, $other['pending']);

                            $others[$k]['pending'] -= $adjust;

                            $amount -= $adjust;
                        }

                        foreach ($purchases as $k => $purchase) {

                            if ($amount <= 0) break;
                            if ($purchase['pending'] <= 0) continue;

                            $adjust = min($amount, $purchase['pending']);

                            $purchases[$k]['pending'] -= $adjust;

                            $amount -= $adjust;
                        }
                    }

                    $openingOutstanding =
                        array_sum(array_column($others, 'pending'))
                        + array_sum(array_column($purchases, 'pending'));



                    $totalPurchase = collect($primaryVouchers)->sum('credit');
                    $totalOthers   = collect($journalVouchers)->sum('credit');
                    $totalPayment  = collect($secondaryVouchers)->sum('debit');

                    $totalCredit = $totalPurchase + $totalOthers;

                    $summary = [
                        'sale'      => $totalCredit,
                        'receipts'  => $totalPayment,
                        'pending'   => $openingOutstanding,
                    ];

                    $primaryLabel = 'Total Credit';
                    $secondaryLabel = 'Total Debit';

                }

            }
            else{

                if ($under === "Sundry Debtors") {
                    // Sales Tab - sirf Sales vouchers, debit side
                    $primaryVouchers = collect($voucherVouchers)
                        ->filter(
                            fn($item) =>
                            strtolower(trim($item['mapped_type'])) === 'sales'
                            && ($item['debit'] ?? 0) > 0
                        )
                       
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    // Receipts Tab - saare Credit entries (koi bhi voucher type)
                    $secondaryVouchers = collect($voucherVouchers)
                        ->filter(function ($item) {

                            return strtolower(trim($item['mapped_type'])) === 'receipt'
                                && ($item['credit'] ?? 0) > 0;

                        })
                        ->sortBy('date')
                        ->values()
                        ->toArray();

                    // Others Tab - saare Debit entries jo Sales nahi hain
                    $journalVouchers = collect($voucherVouchers)
                        ->filter(
                            fn($item) =>
                            strtolower(trim($item['mapped_type'])) !== 'sales'
                            && ($item['debit'] ?? 0) > 0
                        )
                       
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $totalSales = collect($primaryVouchers)->sum('debit');
                    $totalOthers = collect($journalVouchers)->sum('debit');
                    $totalCredit = collect($secondaryVouchers)->sum('credit');

                    $fifoPrimaryVouchers = collect($fifoVouchers)
                        ->where('mapped_type', 'Sales')
                        ->values()
                        ->toArray();

                    $fifoSecondaryVouchers = collect($fifoVouchers)
                        ->filter(fn($v) => $v['credit'] > 0)
                        ->values()
                        ->toArray();

                    $fifoJournalVouchers = collect($fifoVouchers)
                        ->filter(function ($v) {
                            return strtolower($v['mapped_type']) != 'sales'
                                && $v['debit'] > 0;
                        })
                        ->values()
                        ->toArray();
                    // Oldest first — Others
                    $others = collect($fifoJournalVouchers)
                        ->sortBy('date')
                        ->values()
                        ->map(function ($v) {
                            $v['pending'] = $v['debit'];
                            return $v;
                        })
                        ->toArray();

                    // Oldest first — Sales
                    $sales = collect($fifoPrimaryVouchers)
                        ->sortBy('date')
                        ->values()
                        ->map(function ($v) {
                            $v['pending'] = $v['debit'];
                            return $v;
                        })
                        ->toArray();

                    // Oldest first — Receipts
                    $receipts = collect($fifoSecondaryVouchers)
                        ->sortBy('date')
                        ->values()
                        ->toArray();

                    // FIFO allocation: Receipt -> Oldest Others -> Oldest Sales
                    // FIFO allocation: Receipt -> Oldest Others -> Oldest Sales
                    foreach ($receipts as $receipt) {
                        $amount = $receipt['credit'];

                        // STEP-1 : Clear Others first (oldest first)
                        foreach ($others as $index => $other) {
                            if ($amount <= 0) {
                                break;
                            }
                            if ($other['pending'] <= 0) {
                                continue;
                            }
                            $adjust = min($amount, $other['pending']);
                            $others[$index]['pending'] -= $adjust;
                            $amount -= $adjust;
                        }

                        // STEP-2 : Clear Sales (oldest first)
                        foreach ($sales as $index => $sale) {
                            if ($amount <= 0) {
                                break;
                            }

                            if ($sale['pending'] <= 0) {
                                continue;
                            }

                            $adjust = min($amount, $sale['pending']);
                            $sales[$index]['pending'] -= $adjust;
                            $amount -= $adjust;
                        }
                    }

                    $pendingAmount =
                        array_sum(array_column($others, 'pending'))
                        +
                        array_sum(array_column($sales, 'pending'));

                    $openingOutstanding = $pendingAmount;
                    
                    $totalDebit = $totalSales + $totalOthers;

                    $summary=[

                    'sale'=>$totalDebit,

                    'receipts'=>$totalCredit,

                    'pending'=>$openingOutstanding

                    ];

                    $primaryLabel = 'Total Debit';
                    $secondaryLabel = 'Total Credit';

                    $primaryVouchers   = collect($sales)
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $secondaryVouchers = collect($receipts)
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $journalVouchers   = collect($others)
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();


                    

                } elseif ($under === "Sundry Creditors") {
                    // Purchase Tab - sirf Purchase vouchers, credit side
                    $primaryVouchers = collect($fifoVouchers)
                        ->filter(
                            fn($item) =>
                            strtolower(trim($item['mapped_type'])) === 'purchase'
                            && ($item['credit'] ?? 0) > 0
                        )
                        ->filter(function($item) use ($fy, $voucherFrom, $lastTo, $prevFrom, $prevTo){

                                if($fy == 'current'){
                                    return $item['date'] >= $voucherFrom
                                        && $item['date'] <= $lastTo;
                                }

                                return $item['date'] >= $prevFrom
                                    && $item['date'] <= $prevTo;

                            })
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    // Payments Tab - saare Debit entries (koi bhi voucher type)
                    $secondaryVouchers = collect($fifoVouchers)
                        ->filter(function ($item) {

                            return strtolower(trim($item['mapped_type'])) === 'payment'
                                && ($item['debit'] ?? 0) > 0;

                        })
                        ->sortBy('date')
                        ->values()
                        ->toArray();

                    // Others Tab - saare Credit entries jo Purchase nahi hain
                    $journalVouchers = collect($fifoVouchers)
                        ->filter(
                            fn($item) =>
                            strtolower(trim($item['mapped_type'])) !== 'purchase'
                            && ($item['credit'] ?? 0) > 0
                        )
                        ->filter(function ($item) use ($fy, $voucherFrom, $lastTo, $prevFrom, $prevTo) {

                                if($fy == 'current'){
                                    return $item['date'] >= $voucherFrom
                                        && $item['date'] <= $lastTo;
                                }

                                return $item['date'] >= $prevFrom
                                    && $item['date'] <= $prevTo;

                            })
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $totalPurchase = collect($primaryVouchers)->sum('credit');
                    $totalOthers = collect($journalVouchers)->sum('credit');
                    $totalDebit = collect($secondaryVouchers)->sum('debit');

                    // Oldest first — Others
                    $others = collect($journalVouchers)
                        ->sortBy('date')
                        ->values()
                        ->map(function ($v) {
                            $v['pending'] = $v['credit'];
                            return $v;
                        });

                    // Oldest first — Purchases
                    $purchases = collect($primaryVouchers)
                        ->sortBy('date')
                        ->values()
                        ->map(function ($v) {
                            $v['pending'] = $v['credit'];
                            return $v;
                        });

                    // Oldest first — Payments
                    $payments = collect($secondaryVouchers)
                        ->sortBy('date')
                        ->values();

                    // FIFO allocation: Payment -> Oldest Others -> Oldest Purchases
                    foreach ($payments as $payment) {
                        $amount = $payment['debit'];
                        // STEP-1 : Clear Others first (oldest first)
                        foreach ($others as &$other) {
                            if ($amount <= 0) {
                                break;
                            }
                            if ($other['pending'] <= 0) {
                                continue;
                            }
                            $adjust = min($amount, $other['pending']);
                            $other['pending'] -= $adjust;
                            $amount -= $adjust;
                        }

                        // STEP-2 : Clear Purchases (oldest first)
                        foreach ($purchases as &$purchase) {
                            if ($amount <= 0) {
                                break;
                            }
                            if ($purchase['pending'] <= 0) {
                                continue;
                            }
                            $adjust = min($amount, $purchase['pending']);
                            $purchase['pending'] -= $adjust;
                            $amount -= $adjust;
                        }
                    }

                    $pendingAmount =
                        collect($others)->sum('pending')
                        +
                        collect($purchases)->sum('pending');

                    $openingOutstanding = $pendingAmount;

                    $totalCredit = $totalPurchase + $totalOthers;
                    $summary = [
                        'sale' => $totalCredit,
                        'receipts' => $totalDebit,
                        'pending' => $pendingAmount,
                    ];

                    $primaryLabel = 'Total Credit';
                    $secondaryLabel = 'Total Debit';

                    $primaryVouchers = $purchases->toArray();
                    $journalVouchers = $others->toArray();


                    $primaryVouchers = $purchases
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $secondaryVouchers = $payments
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();

                    $journalVouchers = $others
                        ->sortByDesc('date')
                        ->values()
                        ->toArray();
                } else {
                    $primaryVouchers = [];
                    $secondaryVouchers = [];
                    $journalVouchers = [];
                    $primaryLabel = 'Primary';
                    $secondaryLabel = 'Secondary';

                    $summary = [
                        'sale' => 0,
                        'receipts' => 0,
                        'pending' => 0,
                    ];
                }

            }     


            return view(
                'owner.tally.ledger-vouchers',
                compact(
                    'company',
                    'ledger',
                    'vouchers',
                    'summary',
                    'openingBalance',
                    'closingBalance',
                    'salesVouchers',
                    'receiptVouchers',
                    'journalVouchers',
                    'under',
                    'primaryVouchers',
                    'secondaryVouchers',
                    'primaryLabel',
                    'secondaryLabel',
                    'debitBalance',
                    'creditBalance',
                    'currentTotal',
                    'totalDebit',
                    'totalCredit',
                    'openingOutstanding',
                )
            );

        } catch (\Throwable $e) {
            Log::error(
                'Ledger Voucher Error',
                [
                    'message' => $e->getMessage(),
                    'line' => $e->getLine(),
                    'file' => $e->getFile(),
                ]
            );

            return back()->with(
                'error',
                $e->getMessage()
            );
        }
    }






    public function voucherMappings($company)
    {
        $xml = $this->tally->getVoucherTypes($company);

        $xmlObj = simplexml_load_string($xml);

        $voucherTypes = [];

        if ($xmlObj !== false) {

            $nodes = $xmlObj->xpath("//*[local-name()='VOUCHERTYPE']");

            if (!empty($nodes)) {

                foreach ($nodes as $node) {

                    $name = '';

                    if (isset($node->NAME)) {
                        $name = (string) $node->NAME;
                    }

                    if (empty($name) && isset($node['NAME'])) {
                        $name = (string) $node['NAME'];
                    }

                    if (!empty($name)) {
                        $voucherTypes[] = [
                            'name' => $name
                        ];
                    }
                }
            }
        }

        $savedMappings = VoucherMapping::where('company', $company)
            ->pluck('mapped_to', 'voucher_type')
            ->toArray();

        return view(
            'owner.tally.voucher-mappings',
            compact('voucherTypes', 'savedMappings', 'company')
        );
    }


    public function saveVoucherMappings(Request $request)
    {
        $voucherTypes = array_keys($request->mapping);

        VoucherMapping::where('company', $request->company)
            ->whereNotIn('voucher_type', $voucherTypes)
            ->delete();

        foreach ($request->mapping as $voucherType => $mappedTo) {

            VoucherMapping::updateOrCreate(
                [
                    'company' => $request->company,
                    'voucher_type' => $voucherType
                ],
                [
                    'mapped_to' => $mappedTo
                ]
            );
        }

        return back()->with('success', 'Voucher Mapping Saved Successfully.');
    }




    public function asignLedgers($company)
    {
        try {

            $company = urldecode($company);

            $xml = $this->tally->getLedgers($company);

            // Remove invalid XML entities like &#4;
            $xml = preg_replace('/&#x?0*4;?/i', '', $xml);
            $xml = preg_replace('/&#[0-8];|&#1[0-9];|&#2[0-9];|&#3[0-1];/', '', $xml);

            // Remove control characters
            $xml = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xml);

            libxml_use_internal_errors(true);

            $xmlObj = simplexml_load_string($xml);

            if ($xmlObj === false) {
                foreach (libxml_get_errors() as $error) {
                    dump($error->message);
                }
            }

            $xmlObj = simplexml_load_string($xml);

            $ledgers = [];

            
            if ($xmlObj) {

                $nodes = $xmlObj->xpath("//*[local-name()='LEDGER']");

                if ($nodes) {

                    foreach ($nodes as $ledger) {

                        $name = (string) ($ledger['NAME'] ?? '');
                        $under = (string) ($ledger->PARENT ?? '');

                        // Sirf Sundry Debtors aur Sundry Creditors
                        if (
                            in_array(
                                trim($under),
                                ['Sundry Debtors', 'Sundry Creditors']
                            )
                        ) {
                            $ledgers[] = [
                                'name' => $name,
                                'under' => $under,
                            ];
                        }
                    }
                }
            }

            $assignedLedgers = LedgerCollector::leftJoin('rms_collectors', 'rms_collectors.id', '=', 'rms_ledger_collectors.collector_id')
                ->where('rms_ledger_collectors.company', $company)
                ->select(
                    'rms_ledger_collectors.ledger_name',
                    'rms_ledger_collectors.collector_id',
                    'rms_collectors.name as collector_name'
                )
                ->get()
                ->keyBy('ledger_name');


            return view(
                'owner.tally.ledgers-assign',
                compact('company', 'ledgers', 'assignedLedgers')
            );

        } catch (\Exception $e) {
            dd($e->getMessage());
        }
    }


    public function assignLedgers(Request $request)
    {
        $request->validate([
            'collector_id' => 'required',
            'ledgers' => 'required|array'
        ]);

        foreach ($request->ledgers as $item) {

            $ledger = json_decode($item, true);

            LedgerCollector::updateOrCreate(
                [
                    'company' => $request->company,
                    'ledger_name' => $ledger['name'],
                ],
                [
                    'ledger_under' => $ledger['under'],
                    'collector_id' => $request->collector_id,
                ]
            );
        }

        return back()->with('success', 'Collector assigned successfully.');
    }

}
