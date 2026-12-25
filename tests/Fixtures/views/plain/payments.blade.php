<script type="module">
    $('#tblList').DataTable({
        serverSide: true,
        ajax: "{{ route('admin.payments.data') }}",
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'id' },
            { data: 'member.name' },
            { data: 'note' },
            { data: 'action', orderable: false, searchable: false },
        ],
    });
</script>
