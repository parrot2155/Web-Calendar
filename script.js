document.addEventListener('DOMContentLoaded', function () {
    const eventModal = document.getElementById('event-modal');
    const categoryModal = document.getElementById('category-modal');
    const confirmModal = document.getElementById('confirm-modal');
    const sidebarToggle = document.querySelector('.sidebar-toggle');
    const eventForm = document.getElementById('event-form');
    const eventAction = document.getElementById('event-action');
    const eventIdField = document.getElementById('event-id');
    const eventModalTitle = document.getElementById('event-modal-title');
    const eventDateField = document.getElementById('event-date');
    const eventTitleField = document.getElementById('event-title');
    const eventCategoryField = document.getElementById('event-category-id');
    const eventLocationField = document.getElementById('event-location');
    const eventDescriptionField = document.getElementById('event-description');
    const eventDeleteButton = document.getElementById('event-delete-button');
    const confirmDeleteButton = document.getElementById('confirm-delete-button');
    const openCategoryModalButton = document.getElementById('open-category-modal');
    const sidebarStorageKey = 'calendar-sidebar-open';

    function openModal(modal) {
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeModal(modal) {
        modal.setAttribute('aria-hidden', 'true');
    }


    function resetEventForm() {
        eventForm.reset();
        eventAction.value = 'add_event';
        eventIdField.value = '';
        eventModalTitle.textContent = '일정 추가';
        eventDeleteButton.style.display = 'none';
        eventCategoryField.disabled = false;
        eventDateField.readOnly = true;
    }

    function fillEventForm(info) {
        eventAction.value = 'edit_event';
        eventIdField.value = info.id || '';
        eventModalTitle.textContent = '일정 수정';
        eventDateField.value = info.date || '';
        eventTitleField.value = info.title || '';
        eventCategoryField.value = info.categoryId || eventCategoryField.value;
        eventLocationField.value = info.location || '';
        eventDescriptionField.value = info.description || '';
        eventDeleteButton.style.display = 'inline-block';
    }

    function openAddModal(date) {
        resetEventForm();
        eventDateField.value = date;
        openModal(eventModal);
    }

    function openEditModal(info) {
        resetEventForm();
        fillEventForm(info);
        eventDateField.readOnly = true;
        openModal(eventModal);
    }

    document.querySelectorAll('.date-cell').forEach(function (cell) {
        cell.addEventListener('click', function (event) {
            if (event.target.closest('.event-item')) {
                return;
            }
            const date = cell.dataset.date;
            if (date) {
                openAddModal(date);
            }
        });
    });

    document.querySelectorAll('.event-item').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.stopPropagation();
            const info = {
                id: button.dataset.eventId,
                date: button.dataset.eventDate,
                title: button.dataset.eventTitle,
                categoryId: button.dataset.eventCategoryId,
                location: button.dataset.eventLocation,
                description: button.dataset.eventDescription,
            };
            openEditModal(info);
        });
    });

    document.querySelectorAll('[data-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            closeModal(eventModal);
            closeModal(categoryModal);
            closeModal(confirmModal);
        });
    });

    if (openCategoryModalButton) {
        openCategoryModalButton.addEventListener('click', function () {
            openModal(categoryModal);
        });
    }

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function () {
            document.body.classList.toggle('sidebar-open');
            sidebarToggle.setAttribute('aria-expanded', document.body.classList.contains('sidebar-open') ? 'true' : 'false');
        });
    }

    document.body.addEventListener('click', function (event) {
        if (window.innerWidth <= 1100 && document.body.classList.contains('sidebar-open') && event.target === document.body) {
            document.body.classList.remove('sidebar-open');
            if (sidebarToggle) {
                sidebarToggle.setAttribute('aria-expanded', 'false');
            }
        }
    });


    eventDeleteButton.addEventListener('click', function () {
        openModal(confirmModal);
    });

    confirmDeleteButton.addEventListener('click', function () {
        const id = eventIdField.value;
        if (!id) {
            return;
        }
        const deleteForm = document.createElement('form');
        deleteForm.method = 'post';
        deleteForm.style.display = 'none';
        deleteForm.innerHTML = `
            <input type="hidden" name="action" value="delete_event">
            <input type="hidden" name="event_id" value="${id}">
        `;
        document.body.appendChild(deleteForm);
        deleteForm.submit();
    });
});
