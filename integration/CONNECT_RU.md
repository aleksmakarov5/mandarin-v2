# Точки подключения к НОВОЙ CRM (исходники новой карточки и галереи не приложены)

Пакет не перезаписывает ApplicationShow.vue, ApplicationDocumentsTab.vue, policy,
PrintFormContextService, capability service и готовую генерацию остальных форм.
Автоматическая подмена этих файлов по придуманным якорям опасна. Здесь полные
небольшие адаптеры для вставки в реальные места; имена переменных приложения сверить.

## Маршруты
В routes/api.php ВНЕ уже существующих групп auth:

    require __DIR__.'/defectation.php';

Файл уже содержит auth:sanctum и префикс applications/{applicationId}/defectation.
Для существующего POST print-form-generations добавить middleware:

    ->middleware(\App\Modules\Defectation\BlockLegacyHda::class)

Middleware запрещает старый самостоятельный запуск hda, чтобы роль/выбор таблицы
нельзя было обойти старой кнопкой. Остальные формы не меняет. Если есть дополнительные
legacy маршруты создания hda, также блокировать их. Удалить hda из movement-списка
старого PrintFormCapabilityService; новый запуск АСП не вызывает старый invoice builder.

## Gate и роли — обязательно
В существующем AuthServiceProvider/AppServiceProvider::boot определить
Gate generateHiddenDamageAct. Использовать реальные новые role codes, НЕ старые ID 5/6.
Разрешение должно явно возвращать false для СЕРВИСА И ЗАПЧАСТИСТА, включая пользователей
с несколькими ролями; остальным — по действующим правам дела. Не использовать allow-all.
Пример (только если role.code действительно существует):

    Gate::define('generateHiddenDamageAct', function ($user, $application) {
        $role = data_get($user, 'role.code');
        if (!is_string($role) || in_array($role, ['service', 'spare_parts'], true)) return false;
        return Gate::forUser($user)->allows('manageDocuments', $application);
    });

Есть глобальный Gate::before для администратора? Проверить, что он не превращает запрет
для служебной роли в разрешение. Access::canGenerate дополнительно запрещает коды из
config/defectation.php. Настроить реальный role_attribute/список. При неизвестной модели
ролей НЕ включать генерацию до проверки. Для view конкретного Document должна существовать
policy, учитывающая ограничения видимости. При её отсутствии модуль закрыт по умолчанию.

## Вкладка дела
Импорт в компонент карточки дела:

    import ApplicationDefectationTab from './defectation/ApplicationDefectationTab.vue';

В реестр вкладок добавить {code:'defectation', title:'Дефектовка'} и при выборе:

    <ApplicationDefectationTab v-if="activeTab === 'defectation'"
        :key="applicationId" :application-id="applicationId"
        @documents-changed="reloadDocuments"
        @open-gallery="openExistingGallery" />

reloadDocuments — существующая функция обновления документов. openExistingGallery получает
{documentId,fileId,sheetId}; открыть СУЩЕСТВУЮ галерею и текущий файл, сохраняя её удалить/
переместить/копировать. Удаление/перенос фото НЕ удаляет строку дефектовки.

Внутри модуля есть самостоятельный режим галереи с масштабом и редактированием. Чтобы не
дублировать опасные операции над файлами, кнопка «Действия исходной галереи» возвращает
их существующему обработчику. Без этого @open-gallery редактирование работает, действия
удаления/переноса/копирования выполняются в обычной вкладке документов, а не в этом окне.

Несохранённые строки локальные. Родитель при переключении вкладки/дела должен спрашивать
подтверждение или сохранять вкладку через KeepAlive; beforeunload покрывает закрытие окна,
но НЕ автоматически router navigation. В SheetEditor expose hasUnsavedChanges — используйте
его для проверки дочерних редакторов перед размонтированием. Автосохранения без подтверждения нет.

## Плюс в СУЩЕСТВУЮ полноэкранную галерею
Импорт:

    import DefectationPhotoAction from '../defectation/DefectationPhotoAction.vue';

В toolbar (пути импорта/переменные адаптировать к реальному компоненту):

    <DefectationPhotoAction :application-id="applicationId"
        :document-id="document.id" :photo-file-id="currentPhoto.id"
        @saved="refreshDefectationIfOpen" />

Кнопка показывается только при наличии таблицы для этой галереи и права редактирования.
Идентификатор фото фиксируется при открытии формы, чтобы пролистывание фона не сменило связь.
Если несколько таблиц относятся к одному фотокомплекту, пользователь выбирает нужную.

## После изменения порядка фото / удаления / перемещения
В существующем API reorder не меняем алгоритм. После УСПЕШНОГО ответа во frontend:

    import {notifyPhotosChanged} from '../defectation/api';
    notifyPhotosChanged(applicationId, document.id);

Редактор обновит номера, не затрагивая несохранённый текст. Дополнительно он проверяет
порядок каждые 15 секунд, пока вкладка видима. PhotoCatalog должен иметь ТОЧНО тот же
фильтр/сортировку, что и основная галерея и BuildPhotoZip. Номер не сохраняется в rows.
Если старый reorder не блокирует documents и не увеличивает content_revision — исправить
его существующий transaction; модуль не вводит конкурирующий endpoint сортировки.

## Создать из Подтверждающих документов
Импортировать ActCreateModal.vue в ApplicationDocumentsTab.vue. В секции с ФАКТИЧЕСКИМ
кодом Подтверждающих добавить действие «Создать акт скрытых повреждений».
Использовать серверное permissions.generate из GET /defectation/sheets, а не только роль Vue.

    <ActCreateModal v-if="creatingHda" :application-id="applicationId"
        @close="creatingHda = false" @created="reloadDocuments" />

0 таблиц → пояснение; 1 → автоматически выбрана; 2 и больше → select.
В заголовке каждой таблицы тот же компонент получает sheet-id и revision автоматически.
Если у Подтверждающих есть другие формы, не подменять общую кнопку: добавить hda отдельным
пунктом в её список. При выборе hda открывать эту модалку, не старую PrintFormCreateModal.

«Исходящие» и «Подтверждающие» различаются: print_form_types.hda.category=outgoing
(назначение формы), document_types.АСП.category=supporting (место результата). Указать
реальные существующие коды в config, НЕ создавать третью категорию документов defectation.
В movement не должно остаться отдельной кнопки hda.

## Общий генератор
GenerateAct использует существующий DocxFormPreviewGenerator с именованными аргументами
context, formCode, legalEntityId, withFacsimile, withLogo. Если имена отличаются, исправить
только этот вызов. Контекст строится через StandardPrintForm*; единственная повторяемая
таблица — id_row, никакого суммирования всех дефектов дела.

В шаблон hda при необходимости добавить ${img} или ${photo_number} в ту же строку Word,
что ${id_row}/${PartName}/${Work}. Повреждение доступно как ${Сonclusion} (первая буква
кириллическая), ${Conclusion}, ${damage}; эксперт — ${ExpertApinion}. Лишние колонки
не добавляются автоматически: утверждённый шаблон администратор редактирует осознанно.

При успешном результате generated_docx уже поддерживается реестром/скачиванием. PDF
можно получить существующим обработчиком предпросмотра; этот пакет не меняет настройки
LibreOffice и не запускает второй конвертер. Если обязательна автоматическая подготовка
PDF, подключить действующую job BuildOfficePreview после публикации как для других DOCX.
