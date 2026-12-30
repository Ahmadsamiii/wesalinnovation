{{-- حقل ملف يقبل السحب والإفلات، ويعمل حقلًا عاديًا بلا برمجة. --}}
<label class="zone" data-zone data-max="20971520" data-big="{{ __('projects.upload.too_big') }}" data-one="{{ __('projects.upload.one') }}" data-type="{{ __('projects.upload.bad_type') }}">
    <span class="zone-icon"><x-icon name="up" /></span>
    <span class="zone-text"><strong data-zone-name>{{ $label }}</strong><span class="muted" data-zone-hint>{{ __('projects.upload.hint') }}</span></span>
    <input type="file" name="file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.png,.jpg,.jpeg,.zip">
    <span class="zone-error" role="alert" data-zone-error hidden></span>
</label>
