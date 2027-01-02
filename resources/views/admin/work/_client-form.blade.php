<x-admin.work.form id="client-form" title="New client" :store="route('admin.clients.store')" :update="route('admin.clients.update', '__id__')">
    <x-admin.work.field form="client" name="name" label="Client" required maxlength="150" />
    <x-admin.work.field form="client" name="contact_name" label="Contact person" maxlength="150" />
    <div class="row">
        <div class="col"><x-admin.work.field form="client" name="phone" label="Phone" type="tel" maxlength="30" /></div>
        <div class="col"><x-admin.work.field form="client" name="email" label="Email" type="email" maxlength="150" /></div>
    </div>
    <x-admin.work.field form="client" name="note" label="Note" type="textarea" maxlength="1000" />
    <x-admin.work.field form="client" name="is_active" label="Status" required :options="['1' => 'Active', '0' => 'Inactive']" />
</x-admin.work.form>
