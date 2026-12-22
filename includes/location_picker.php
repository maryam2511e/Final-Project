<?php
// Ensure defaults exist so notices never trigger
$defaultCountry = $defaultCountry ?? 1; // Pakistan
$defaultState   = $defaultState   ?? '';
$defaultCity    = $defaultCity    ?? '';
?>
<div class="row g-3">
  <div class="col-md-4">
    <label for="country_id" class="form-label">Country <span class="text-danger">*</span></label>
    <select name="country_id" id="country_id" class="form-select">
      <option value="">-- Select Country --</option>
      <?php foreach ($countries as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= (old($_POST, 'country_id', (string)$defaultCountry) == $c['id']) ? 'selected' : '' ?>>
          <?= e($c['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="col-md-4">
    <label for="state_id" class="form-label">State / Province <span class="text-danger">*</span></label>
    <select name="state_id" id="state_id" class="form-select">
      <option value="">-- Select State --</option>
      <?php foreach ($states as $s): ?>
        <option value="<?= (int)$s['id'] ?>" data-country="<?= (int)$s['country_id'] ?>"
          <?= (old($_POST, 'state_id', (string)$defaultState) == $s['id']) ? 'selected' : '' ?>>
          <?= e($s['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="col-md-4">
    <label for="city_id" class="form-label">City <span class="text-danger">*</span></label>
    <input type="text" id="city_search" class="form-control form-control-sm mb-1" placeholder="Type to filter city (e.g. K)...">
    <select name="city_id" id="city_id" class="form-select">
      <option value="">-- Select City --</option>
      <?php foreach ($cities as $ct): ?>
        <option value="<?= (int)$ct['id'] ?>" data-state="<?= (int)$ct['state_id'] ?>"
          <?= (old($_POST, 'city_id', (string)$defaultCity) == $ct['id']) ? 'selected' : '' ?>>
          <?= e($ct['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const country = document.getElementById('country_id');
  const state   = document.getElementById('state_id');
  const city    = document.getElementById('city_id');
  const search  = document.getElementById('city_search');
  if (!country || !state || !city) return;

  function filterStates() {
    const cid = country.value;
    Array.from(state.options).forEach((opt, i) => {
      if (i === 0) return;
      opt.hidden = cid !== '' && opt.dataset.country !== cid;
    });
    filterCities();
  }

  function filterCities() {
    const sid = state.value;
    const term = (search ? search.value : '').trim().toLowerCase();
    Array.from(city.options).forEach((opt, i) => {
      if (i === 0) return;
      const matchesState = sid === '' || opt.dataset.state === sid;
      const text = opt.text.toLowerCase();
      const matchesText = term === '' || text.startsWith(term) || text.includes(term);
      opt.hidden = !(matchesState && matchesText);
    });
  }

  country.addEventListener('change', filterStates);
  state.addEventListener('change', filterCities);
  if (search) search.addEventListener('input', filterCities);
  filterStates();
});
</script>