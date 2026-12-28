<form method="POST" action="{{ $action }}" class="d-flex flex-wrap gap-2">
    @csrf
    <input class="form-control w-auto" name="note" maxlength="255" placeholder="Note (optional)" aria-label="Note">
    <button class="btn btn-success" name="decision" value="approve">Approve</button>
    <button class="btn btn-outline-danger" name="decision" value="reject">Reject</button>
</form>
