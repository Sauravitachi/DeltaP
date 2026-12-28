@php($colour = ['pending' => 'yellow', 'approved' => 'green', 'rejected' => 'red', 'cancelled' => 'secondary'][$leave->status])
<span class="badge bg-{{ $colour }}-lt">{{ ucfirst($leave->status) }}</span>
