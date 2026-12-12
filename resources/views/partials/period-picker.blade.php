<dialog id="period-panel" class="period-panel" aria-labelledby="period-label" aria-describedby="period-limit" hidden>
    <div class="period-body">
        <div class="period-presets" role="group" aria-label="Pilihan cepat"></div>
        <div class="period-calendar">
            <div class="period-navigation">
                <button type="button" data-month-step="-1" aria-label="Bulan sebelumnya">@include('partials.icon', ['icon' => 'chevron'])</button>
                <button type="button" data-month-step="1" aria-label="Bulan berikutnya">@include('partials.icon', ['icon' => 'chevron'])</button>
            </div>
            <div class="period-months"></div>
        </div>
    </div>
    <footer class="period-footer">
        <div>
            <p class="period-preview"></p>
            <p id="period-limit">Maksimal 93 hari</p>
            <span class="period-announcement" role="status" aria-live="polite" aria-atomic="true"></span>
        </div>
        <div class="period-footer-buttons">
            <button type="button" data-period-cancel>Batal</button>
            <button type="submit" form="report-form" class="primary" data-period-apply>Terapkan</button>
        </div>
    </footer>
</dialog>
