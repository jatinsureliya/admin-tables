<x-admin-tables::texts />
<x-admin-tables::filters>
    <x-admin-tables::select name="status" label="Status" :options="[0 => 'Open', 1 => 'Paid <b>']" :selected="0" />
    <x-admin-tables::number name="amount_from" label="Amount from" />
    <x-admin-tables::dates />
</x-admin-tables::filters>
<table id="tblList" class="table"><thead><tr>
    <th>#</th><th>Member</th><th>Amount</th><th>Note</th><th>Badge</th><th>Created</th><th>Action</th>
</tr></thead></table>
<script>
    $(function () {
        window.table = $('#tblList').DataTable({
            ajax: "{{ route('admin.payments.data') }}",
            columns: [
                { data: 'DT_RowIndex', name: 'id', orderable: true },
                { data: 'member.name', name: 'member.name', orderable: true, searchable: true },
                { data: 'amount', orderable: true, searchable: true },
                { data: 'note', orderable: true, searchable: true },
                { data: 'badge' },
                {
                    data: 'created_at',
                    orderable: true,
                    render: function (data) {
                        return data ? data.slice(0, 10) : '';
                    },
                },
                { data: 'action' },
            ],
            buttons: adminTables.exportMenu('Payments'),
        });
    });
</script>
