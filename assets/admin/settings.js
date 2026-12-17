(function () {
    var form = document.getElementById('ys-settings-form');
    var config = window.yourstoryzSettings || {};

    if (!form) {
        return;
    }

    var saveBar = form.querySelector('.ys-savebar');
    var markDirty = function () {
        if (saveBar) {
            saveBar.classList.add('is-dirty');
        }
    };

    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);

    var autoImport = document.getElementById('yourstoryz_auto_import');
    var interval = form.querySelector('[data-ys-interval]');

    if (autoImport && interval) {
        autoImport.addEventListener('change', function () {
            interval.hidden = !autoImport.checked;
        });
    }

    var slug = document.getElementById('yourstoryz_slug');
    var slugPreview = form.querySelector('[data-ys-slug-preview]');

    var slugPrefix = slugPreview ? slugPreview.getAttribute('data-ys-prefix') : null;
    var slugSuffix = slugPreview ? slugPreview.getAttribute('data-ys-suffix') || '' : '';

    if (slug && slugPreview && slugPrefix !== null) {
        slug.addEventListener('input', function () {
            var value = slug.value.trim().toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '');
            var url = slugPrefix + (value || slug.placeholder) + slugSuffix;

            slugPreview.textContent = url;
            slugPreview.href = url;
        });
    }

    var company = document.getElementById('yourstoryz_company_id');
    var departmentList = form.querySelector('[data-ys-department-list]');
    var noDepartments = form.querySelector('[data-ys-no-departments]');
    var departmentsHint = form.querySelector('[data-ys-departments-hint]');
    var hintText = departmentsHint ? departmentsHint.textContent : '';
    var departmentModes = form.querySelectorAll('input[name="yourstoryz_departments"]');

    var departmentOptions = function () {
        return Array.from(departmentList.querySelectorAll('label'));
    };

    var setDepartments = function (items) {
        departmentOptions().forEach(function (option) {
            option.remove();
        });

        items.forEach(function (item) {
            var label = document.createElement('label');
            var checkbox = document.createElement('input');
            var name = document.createElement('span');

            checkbox.type = 'checkbox';
            checkbox.name = 'yourstoryz_department_ids[]';
            checkbox.value = String(item.id);
            name.textContent = item.name;
            label.append(checkbox, name);
            departmentList.insertBefore(label, noDepartments);
        });

        noDepartments.hidden = items.length > 0;
    };

    if (departmentList) {
        departmentModes.forEach(function (mode) {
            mode.addEventListener('change', function () {
                departmentList.hidden = mode.value !== 'selected' || !mode.checked;
            });
        });
    }

    if (company && departmentList && noDepartments && config.departmentsUrl) {
        var loadedCompany = company.value;

        company.addEventListener('change', function () {
            var previousOptions = departmentOptions();
            var previousEmpty = noDepartments.hidden;

            if (!company.value) {
                loadedCompany = '';
                setDepartments([]);

                return;
            }

            company.disabled = true;

            var restore = function (message) {
                company.value = loadedCompany;
                setDepartments([]);
                previousOptions.forEach(function (option) {
                    departmentList.insertBefore(option, noDepartments);
                });
                noDepartments.hidden = previousEmpty;
                departmentsHint.textContent = message;
            };

            fetch(config.departmentsUrl + '&company=' + encodeURIComponent(company.value), { credentials: 'same-origin' })
                .then(function (response) {
                    return response.json();
                })
                .then(function (body) {
                    if (body.success) {
                        loadedCompany = company.value;
                        setDepartments(body.data);
                        departmentsHint.textContent = hintText;
                    } else {
                        restore((body.data && body.data.message) || config.departmentsFailed);
                    }
                })
                .catch(function () {
                    restore(config.departmentsFailed);
                })
                .finally(function () {
                    company.disabled = false;
                });
        });
    }

    document.querySelectorAll('[data-ys-confirm]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (!window.confirm(config.confirmDisconnect)) {
                event.preventDefault();
            }
        });
    });
})();
