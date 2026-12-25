<?php

namespace Shree\AdminTables\Tests\Fixtures;

use Illuminate\Http\Request;
use Shree\AdminTables\FiltersTables;
use Shree\AdminTables\Like;
use Yajra\DataTables\Facades\DataTables;

class PaymentController
{
    use FiltersTables;

    public function data(Request $request)
    {
        $query = Payment::query()->with('member');
        $this->filterExact($query, $request, ['status', 'member' => 'member_id']);
        $this->filterDates($query, $request);
        $this->filterAmount($query, $request);

        return DataTables::eloquent($query)
            ->filterColumn('note', fn ($query, $keyword) => $query->where('payments.note', 'like', Like::contains($keyword)))
            ->editColumn('amount', fn (Payment $payment) => number_format((float) $payment->amount, 2))
            ->addColumn('badge', fn (Payment $payment) => '<b>'.($payment->status ? 'Paid' : 'Open').'</b><br>now')
            ->addColumn('action', fn () => '<button>Pay</button>')
            ->addIndexColumn()
            ->withQuery('total', $this->totalOf('amount'))
            ->rawColumns(['badge', 'action'])
            ->only(['DT_RowIndex', 'id', 'member.name', 'member', 'amount', 'note', 'badge', 'created_at', 'action'])
            ->toJson();
    }
}
