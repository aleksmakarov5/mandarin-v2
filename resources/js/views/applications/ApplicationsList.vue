<template>
    <div class="applications-container">
        <!-- 1. ДЕСКТОПНЫЙ РЕЖИМ: КОМПАКТНАЯ ТАБЛИЦА С ДВУХУРОВНЕВЫМ ФОНОМ ТАЙМЕРОВ -->
        <div class="applications-table-wrapper d-none d-lg-block"
            :class="{ 'fit-screen': currentTab !== 'applications' && currentTab !== 'archive' }">
            <table class="table table-bordered table-mandarin mb-0 align-middle"
                :class="{ 'table-fit': currentTab !== 'applications' && currentTab !== 'archive' }">
                <thead>
                    <!-- 1 СТРОКА: СИНИЕ ЗАГОЛОВКИ -->
                    <tr class="header-blue">
                        <th class="col-num text-center">#</th>
                        <th class="col-dog text-center">Дог</th>
                        <th class="col-status text-center">Статус</th>
                        <!-- Столбец Согл/Опл отображается только во вкладке «Направления» -->
                        <th v-if="showFinanceStatusColumn" class="col-soglas text-center">
                            Согл/Опл
                        </th>
                        <th class="col-id text-center">#</th>
                        <th class="col-mrk">МРК</th>
                        <th class="col-city">Город</th>
                        <th class="col-sk text-center">СК</th>
                        <th class="col-sto text-center">СТО</th>
                        <th class="col-lawyer text-center">Юрист</th>
                        <th class="col-ub">№ убытка</th>
                        <th v-if="canViewSensitiveRegistryColumns" class="col-client">
                            Клиент
                        </th>
                        <th v-if="canViewSensitiveRegistryColumns" class="col-phone">
                            Телефон
                        </th>
                        <th class="col-car">Авто</th>
                        <th class="col-gnz">ГРЗ</th>
                        <th class="col-date text-center">Дата</th>
                        <th class="col-type">Тип</th>
                        <th class="col-stoa">СТОА</th>

                        <!-- Финансовые столбцы в «Направлениях» и «Архиве» -->
                        <template v-if="showFinancialColumns">
                            <th class="col-fin text-end">Сумма СК</th>
                            <th class="col-fin text-end">Сумма З/Ч</th>
                            <th class="col-fin text-end">Работы</th>
                            <th class="col-fin text-end">Доп. расх</th>
                            <th class="col-fin text-end">Оплата СК</th>
                            <th class="col-fin text-end">Оплата СТО</th>
                            <th class="col-fin-wide text-end">Прибыль</th>
                        </template>

                        <th class="col-trash text-center" v-if="canViewSensitiveRegistryColumns"></th>
                        <th class="col-vin">VIN</th>
                    </tr>

                    <!-- 2 СТРОКА: ФИЛЬТРЫ -->
                    <tr class="header-filters">
                        <th class="col-num text-center p-0">
                            <button class="btn btn-sm btn-link text-white p-0"
                                style="font-size: 0.72rem; text-decoration: none;" @click="resetAllFilters"
                                title="Сбросить все фильтры">
                                <i class="bi bi-x-circle-fill"></i>
                            </button>
                        </th>
                        <th class="col-dog"></th>
                        <th class="col-status">
                            <MultiSelectDropdown id="f-status" placeholder="Статус" :options="statusOptions"
                                v-model="filters.status_ids" @change="fetchItems(1)" min-width="190px" />
                        </th>
                        <!-- Фильтр фин. статуса только в Направлениях -->
                        <th v-if="showFinanceStatusColumn" class="col-soglas">
                            <MultiSelectDropdown id="f-fin-status" placeholder="Согл/Опл"
                                :options="financeStatusOptions" v-model="filters.finance_status_ids"
                                @change="fetchItems(1)" min-width="190px" />
                        </th>
                        <th class="col-id">
                            <input v-model="filters.id" @input="debounceFetch" type="text"
                                class="form-control-table text-center" />
                        </th>
                        <th class="col-mrk">
                            <MultiSelectDropdown id="f-mrk" placeholder="Все" :options="employeeOptions"
                                v-model="filters.mrk_ids" @change="fetchItems(1)" min-width="170px" />
                        </th>
                        <th class="col-city">
                            <MultiSelectDropdown id="f-city" placeholder="Все" :options="cityOptions"
                                v-model="filters.city_ids" @change="fetchItems(1)" min-width="150px" />
                        </th>
                        <th class="col-sk">
                            <MultiSelectDropdown id="f-sk" placeholder="СК" :options="insuranceOptions"
                                v-model="filters.insurance_ids" @change="fetchItems(1)" min-width="180px" />
                        </th>
                        <th class="col-sto">
                            <input v-model="filters.sto_name" @input="debounceFetch" type="text"
                                class="form-control-table" placeholder="СТО" />
                        </th>
                        <th class="col-lawyer"></th>
                        <th class="col-ub">
                            <input v-model="filters.ub_number" @input="debounceFetch" type="text"
                                class="form-control-table" placeholder="№ убытка" />
                        </th>
                        <th class="col-client" v-if="canViewSensitiveRegistryColumns">
                            <input v-model="filters.ClientName" @input="debounceFetch" type="text"
                                class="form-control-table" placeholder="Клиент" />
                        </th>
                        <th class="col-phone" v-if="canViewSensitiveRegistryColumns">
                            <input v-model="filters.ClientPhone" @input="debounceFetch" type="text"
                                class="form-control-table" placeholder="Телефон" />
                        </th>
                        <th class="col-car">
                            <input v-model="filters.CarModel" @input="debounceFetch" type="text"
                                class="form-control-table" placeholder="Авто" />
                        </th>
                        <th class="col-gnz">
                            <input v-model="filters.gnz" @input="debounceFetch" type="text" class="form-control-table"
                                placeholder="ГРЗ" />
                        </th>
                        <th class="col-date"></th>
                        <th class="col-type">
                            <MultiSelectDropdown id="f-ub-type" placeholder="Тип"
                                :options="[{ value: 0, label: 'Осаго' }, { value: 1, label: 'Каско' }]"
                                v-model="filters.ub_types" @change="fetchItems(1)" min-width="110px" />
                        </th>
                        <th class="col-stoa">
                            <MultiSelectDropdown id="f-branch" placeholder="СТОА" :options="branchOptions"
                                v-model="filters.branch_ids" @change="fetchItems(1)" min-width="180px" />
                        </th>

                        <template v-if="showFinancialColumns">
                            <th class="col-fin"></th>
                            <th class="col-fin"></th>
                            <th class="col-fin"></th>
                            <th class="col-fin"></th>
                            <th class="col-fin"></th>
                            <th class="col-fin"></th>
                            <th class="col-fin-wide"></th>
                        </template>

                        <th class="col-trash" v-if="canViewSensitiveRegistryColumns"></th>
                        <th class="col-vin">
                            <input v-model="filters.vin" @input="debounceFetch" type="text" class="form-control-table"
                                placeholder="VIN" />
                        </th>
                    </tr>
                </thead>

                <tbody>
                    <tr v-for="(item, idx) in items" :key="item.id" class="data-row"
                        :style="getRowBackgroundStyle(item)" @click="openApplication(item.id)">
                        <!-- 1. Индекс '#' (ярко-красный при срочности) -->
                        <td class="col-num text-center fw-bold" :class="{ 'urgent-cell-red': isItemUrgent(item) }">
                            <div class="cell-truncate">{{ (pagination.current_page - 1) * 50 + (idx + 1) }}</div>
                        </td>
                        <!-- 2. Дог -->
                        <td class="col-dog text-center p-0">
                            <span v-if="item.dogovor" class="dog-badge dog-yes">да</span>
                            <span v-else class="dog-badge dog-no">нет</span>
                        </td>

                        <!-- 3. СТАТУС ДЕЛА -->
                        <td class="col-status text-center p-1">
                            <div class="status-compact-pill cell-truncate" :style="{
                                backgroundColor: item.status?.bg_color || item.status_theme || '#fef08a',
                                color: item.status?.text_color || '#1e293b',
                            }" @mouseenter="handleStatusMouseEnter($event, item, 'app')"
                                @mouseleave="handleCellMouseLeave">
                                {{ item.status?.name || item.StatusName || 'Без статуса' }}
                            </div>
                        </td>

                        <!-- 4. СОГЛ/ОПЛ (ФИН. СТАТУС ТОЛЬКО В НАПРАВЛЕНИЯХ) -->
                        <td v-if="showFinanceStatusColumn" class="col-soglas text-center p-1">
                            <div v-if="hasActiveFinanceStatus(item)" class="status-compact-pill cell-truncate" :style="{
                                backgroundColor: item.finance_status?.bg_color || item.financeStatus?.bg_color || item.soglas_bg || '#dcfce7',
                                color: item.finance_status?.text_color || item.financeStatus?.text_color || item.soglas_color || '#15803d',
                            }" @mouseenter="handleStatusMouseEnter($event, item, 'fin')"
                                @mouseleave="handleCellMouseLeave">
                                {{ getFinanceStatusTitle(item) }}
                            </div>
                            <span v-else class="text-muted small">—</span>
                        </td>

                        <!-- 5. # ID -->
                        <td class="col-id text-center fw-bold text-dark">
                            <div class="registry-id-with-chat">
                                <span>{{ item.id }}</span>
                                <RouterLink v-if="mailUnreadFor(item.id)" class="badge rounded-pill bg-danger text-decoration-none"
                                    :aria-label="`Непрочитанных писем: ${mailUnreadFor(item.id)}`"
                                    :to="{name: 'applications.correspondence', params: {id: item.id}}" @click.stop>
                                    {{ mailUnreadFor(item.id) > 99 ? '99+' : mailUnreadFor(item.id) }}
                                </RouterLink>

                                <button v-if="chatUnreadFor(item.id) > 0" type="button" class="registry-chat-unread"
                                    :title="`Открыть чат: непрочитанных ${chatUnreadFor(item.id)}`"
                                    :aria-label="`Чат дела ${item.id}, непрочитанных ${chatUnreadFor(item.id)}`"
                                    @click.stop="openApplicationChat(item.id)">
                                    {{
                                        chatUnreadFor(item.id) > 99
                                            ? '99+'
                                            : chatUnreadFor(item.id)
                                    }}
                                </button>
                            </div>
                        </td>

                        <!-- 6. МРК -->
                        <td class="col-mrk">
                            <div class="cell-truncate"
                                @mouseenter="handleCellMouseEnter($event, item.mrk?.last_name || item.mrk?.name)"
                                @mouseleave="handleCellMouseLeave">
                                {{ item.mrk?.last_name || item.mrk?.name || '—' }}
                            </div>
                        </td>

                        <!-- 7. Город -->
                        <td class="col-city">
                            <div class="cell-truncate" @mouseenter="handleCellMouseEnter($event, item.city?.name)"
                                @mouseleave="handleCellMouseLeave">
                                {{ item.city?.name || '—' }}
                            </div>
                        </td>

                        <!-- 8. СК -->
                        <td class="col-sk text-center">
                            <span class="badge-sk cell-truncate d-inline-block" :style="{
                                backgroundColor: item.insurance_company?.bg_color || item.insuranceCompany?.bg_color || '#fce7f3',
                                color: item.insurance_company?.text_color || item.insuranceCompany?.text_color || '#be185d',
                                border: '1px solid ' + (item.insurance_company?.text_color || item.insuranceCompany?.text_color || '#be185d') + '44'
                            }">
                                {{ item.insurance_company?.name || item.insuranceCompany?.name || '—' }}
                            </span>
                        </td>

                        <!-- 9. СТО -->
                        <!-- Ячейка СТО в таблице -->
                        <td class="col-sto text-center">
                            <span class="badge-sto" :style="getServiceBadgeStyle(item)" :title="getServiceName(item)">
                                {{ getServiceName(item) }}
                            </span>
                        </td>

                        <!-- 10. ЮРИСТ (ОТДЕЛЬНЫЙ КОМПОНЕНТ) -->
                        <td class="col-lawyer text-center" @click.stop>
                            <ApplicationLawyerBadge :item="item" @hover="handleCellMouseEnter"
                                @leave="handleCellMouseLeave" />
                        </td>

                        <!-- 11. № убытка -->
                        <td class="col-ub">
                            <div class="cell-truncate font-monospace"
                                @mouseenter="handleCellMouseEnter($event, item.numberInsuranceCompanyApplication || item.ub_number)"
                                @mouseleave="handleCellMouseLeave">
                                {{ item.numberInsuranceCompanyApplication || item.ub_number || '—' }}
                            </div>
                        </td>

                        <!-- 12. Клиент -->
                        <td v-if="canViewSensitiveRegistryColumns" class="col-client">
                            <div class="cell-truncate text-uppercase"
                                @mouseenter="handleCellMouseEnter($event, item.ClientName)"
                                @mouseleave="handleCellMouseLeave">
                                {{ item.ClientName || '—' }}
                            </div>
                        </td>

                        <!-- 13. Телефон (целиком) -->
                        <td v-if="canViewSensitiveRegistryColumns" class="col-phone text-nowrap">
                            <a v-if="item.ClientPhone" :href="'tel:' + item.ClientPhone"
                                class="text-decoration-none text-dark fw-medium text-nowrap"
                                style="font-size: 0.72rem; letter-spacing: -0.2px;" @click.stop>
                                {{ item.ClientPhone }}
                            </a>

                            <span v-else class="text-muted">—</span>
                        </td>

                        <!-- 14. Авто -->
                        <td class="col-car">
                            <div class="cell-truncate text-uppercase fw-medium"
                                @mouseenter="handleCellMouseEnter($event, item.CarModel)"
                                @mouseleave="handleCellMouseLeave">
                                {{ item.CarModel || '—' }}
                            </div>
                        </td>

                        <!-- 15. ГРЗ с флагом РФ -->
                        <td class="col-gnz text-center p-0">
                            <div class="plate-ru-container text-nowrap">
                                <div class="plate-ru flex-shrink-0">
                                    <span class="plate-number">{{ parseGnz(item.gnz).number }}</span>
                                    <div v-if="parseGnz(item.gnz).region" class="plate-region-box">
                                        <span class="plate-region">{{ parseGnz(item.gnz).region }}</span>
                                        <div class="plate-flag-row">
                                            <span class="plate-rus-text">RUS</span>
                                            <span class="plate-flag">
                                                <span class="flag-white"></span>
                                                <span class="flag-blue"></span>
                                                <span class="flag-red"></span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </td>

                        <!-- 16. Дата -->
                        <td class="col-date text-center small">
                            <div class="cell-truncate">{{ formatDate(item.created_at) }}</div>
                        </td>

                        <!-- 17. Тип убытка -->
                        <td class="col-type">
                            <div class="cell-truncate">{{ item.ub_type === 1 ? 'Каско' : 'Осаго' }}</div>
                        </td>

                        <!-- 18. СТОА -->
                        <td class="col-stoa">
                            <div class="cell-truncate"
                                @mouseenter="handleCellMouseEnter($event, item.our_company?.name)"
                                @mouseleave="handleCellMouseLeave">
                                {{ item.our_company?.name || 'ООО "Мандарин групп"' }}
                            </div>
                        </td>

                        <!-- Финансовые колонки -->
                        <template v-if="showFinancialColumns">
                            <td class="col-fin text-end fw-medium">
                                {{ formatMoney(item.registry_finance?.sum_sk) }} р.
                            </td>
                            <td class="col-fin text-end fw-medium">
                                <div class="cell-truncate">
                                    {{ formatMoney(item.registry_finance?.sum_zap) }} р.
                                </div>
                            </td>
                            <td class="col-fin text-end fw-medium">
                                <div class="cell-truncate">
                                    {{ formatMoney(item.registry_finance?.repair) }} р.
                                </div>
                            </td>
                            <td class="col-fin text-end fw-medium">
                                <div class="cell-truncate">
                                    {{ formatMoney(item.registry_finance?.extra_costs) }} р.
                                </div>
                            </td>
                            <td class="col-fin text-end fw-medium">
                                <div class="cell-truncate">
                                    {{ formatRegistryDate(item.registry_finance?.paid_sk_date) }}
                                </div>
                            </td>
                            <td class="col-fin text-end fw-medium">
                                <div class="cell-truncate">
                                    {{ formatRegistryDate(item.registry_finance?.paid_sto_date) }}
                                </div>
                            </td>
                            <td class="col-fin-wide text-end" :class="getRemainClass(item.registry_finance)">
                                <div class="registry-remains-value"
                                    :title="item.registry_finance?.remains === null
                                        ? 'Финансовый расчёт недоступен'
                                        : `${formatRegistryMoney(item.registry_finance.remains)} (${formatPercent(item.registry_finance.remains_percent)}%)`">
                                    <span class="registry-remains-amount">
                                        {{ formatRegistryMoney(item.registry_finance?.remains) }}
                                    </span>

                                    <span v-if="item.registry_finance?.remains_percent !== null
                                        && item.registry_finance?.remains_percent !== undefined"
                                        class="registry-remains-percent">
                                        ({{ formatPercent(item.registry_finance.remains_percent) }}%)
                                    </span>
                                </div>
                            </td>
                        </template>

                        <!-- Корзина -->
                        <td class="col-trash text-center p-0" @click.stop v-if="canViewSensitiveRegistryColumns">
                            <button class="btn btn-link btn-sm text-secondary p-0" @click="moveToTrash(item)">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </td>

                        <!-- VIN -->
                        <td class="col-vin">
                            <div class="cell-truncate font-monospace small text-uppercase"
                                @mouseenter="handleCellMouseEnter($event, item.vin)" @mouseleave="handleCellMouseLeave">
                                {{ item.vin || '—' }}
                            </div>
                        </td>
                    </tr>

                    <tr v-if="items.length === 0 && !loading">
                        <td :colspan="visibleTableColumnCount" class="text-center py-5 text-muted">
                            Дела не найдены
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- 2. МОБИЛЬНАЯ ВЕРХНЯЯ СТРОКА: ПОИСК + КНОПКА "ФИЛЬТРЫ" (< 992px) -->
        <div class="mobile-filter-bar d-lg-none bg-white p-2 border-bottom shadow-sm mb-1">
            <div class="d-flex align-items-center gap-2">
                <div class="input-group input-group-sm flex-grow-1">
                    <span class="input-group-text bg-light text-muted border-end-0 py-0"><i
                            class="bi bi-search"></i></span>
                    <input v-model="filters.CarModel" @input="debounceFetch" type="text"
                        class="form-control border-start-0 ps-0" placeholder="Поиск по авто, клиенту, ГНЗ..." />
                    <button v-if="filters.CarModel" class="btn btn-outline-secondary py-0"
                        @click="filters.CarModel = ''; fetchItems(1)">
                        <i class="bi bi-x"></i>
                    </button>
                </div>

                <button class="btn btn-sm mob-filter-btn d-flex align-items-center text-nowrap"
                    :class="{ 'btn-warning text-dark fw-bold': activeFiltersCount > 0, 'btn-outline-dark': activeFiltersCount === 0 }"
                    @click="isMobileFilterOpen = true">
                    <i class="bi bi-funnel-fill me-1"></i>
                    <span>Фильтры</span>
                    <span v-if="activeFiltersCount > 0" class="badge bg-dark text-white rounded-pill ms-1"
                        style="font-size: 0.65rem;">
                        {{ activeFiltersCount }}
                    </span>
                </button>

                <button v-if="activeFiltersCount > 0" class="btn btn-sm btn-outline-danger p-1" @click="resetAllFilters"
                    title="Сбросить все фильтры">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>

        <!-- 3. МОБИЛЬНЫЙ СПИСОК ПЛИТОК/КАРТОЧЕК (< 992px, ОТДЕЛЬНЫЙ МОДУЛЬ) -->
        <div class="mobile-registry-list d-lg-none px-1 py-1">
            <div v-for="item in items" :key="'mob-' + item.id" class="registry-mobile-entry">
                <button v-if="chatUnreadFor(item.id) > 0" type="button" class="registry-mobile-chat"
                    @click="openApplicationChat(item.id)">
                    <i class="bi bi-chat-dots" aria-hidden="true"></i>
                    Чат дела №{{ item.id }}

                    <span class="registry-chat-unread">
                        {{
                            chatUnreadFor(item.id) > 99
                                ? '99+'
                                : chatUnreadFor(item.id)
                        }}
                    </span>
                </button>

                <RouterLink v-if="mailUnreadFor(item.id)" class="d-inline-block mb-1 text-decoration-none" :to="{name: 'applications.correspondence', params: {id: item.id}}">
                    Почта дела №{{ item.id }} <span class="badge rounded-pill bg-danger">{{ mailUnreadFor(item.id) > 99 ? '99+' : mailUnreadFor(item.id) }}</span>
                </RouterLink>
                <RegistryMobileCard :item="item"
                    :has-financial-columns="showFinancialColumns"
                    :can-view-sensitive-data="canViewSensitiveRegistryColumns" @open="openApplication" />
            </div>
            <div v-if="items.length === 0 && !loading" class="text-center py-5 text-muted bg-white rounded shadow-sm">
                <i class="bi bi-inbox fs-2 d-block text-secondary mb-1"></i>
                Дела не найдены
            </div>
        </div>

        <!-- 4. ПАГИНАЦИЯ (ОТДЕЛЬНЫЙ МОДУЛЬ) -->
        <RegistryPagination :pagination="pagination" @change="fetchItems" />

        <!-- 5. МОБИЛЬНАЯ ВЫЕЗЖАЮЩАЯ ШТОРКА ФИЛЬТРОВ (ОТДЕЛЬНЫЙ МОДУЛЬ) -->
        <RegistryMobileFilterDrawer :is-open="isMobileFilterOpen" :filters="filters" :status-options="statusOptions"
            :finance-status-options="financeStatusOptions" :employee-options="employeeOptions"
            :city-options="cityOptions" :insurance-options="insuranceOptions" :total="pagination.total"
            @close="isMobileFilterOpen = false" @apply="applyMobileFilters" @reset="resetAllFilters" />

        <!-- 6. ПАРЯЩИЙ БЕЛЫЙ ТУЛТИП (ОТДЕЛЬНЫЙ МОДУЛЬ) -->
        <RegistryTooltip :tooltip="tooltip" />
    </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue';
import { useAuthStore } from '../../stores/auth';
import { useRoute, useRouter } from 'vue-router';
import axios from 'axios';
import { caseChatState }
    from '../../modules/case-chat/caseChatState';
import { mailUnreadFor } from '../../modules/mail/mailSummary';
// Дочерние компоненты
import MultiSelectDropdown from '../../components/MultiSelectDropdown.vue';
import ApplicationLawyerBadge from '../../components/applications/ApplicationLawyerBadge.vue';
import RegistryMobileCard from '../../components/applications/registry/RegistryMobileCard.vue';
import RegistryPagination from '../../components/applications/registry/RegistryPagination.vue';
import RegistryMobileFilterDrawer from '../../components/applications/registry/RegistryMobileFilterDrawer.vue';
import RegistryTooltip from '../../components/applications/registry/RegistryTooltip.vue';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

function chatUnreadFor(applicationId) {
    return Number(
        caseChatState.summary.by_case[String(applicationId)] || 0
    );
}


function openApplicationChat(id) {
    router.push({
        path: `/applications/${Number(id)}`,
        query: {
            from_tab: currentTab.value,
            case_chat: '1',
        },
    });
}

const currentUser = computed(() => authStore.user || {});

const currentRole = computed(() => {
    return String(
        currentUser.value.role
        || currentUser.value.group?.code
        || ''
    ).toLowerCase();
});

const currentGroupId = computed(() => {
    return Number(
        currentUser.value.user_group_id
        ?? currentUser.value.GroupId
        ?? currentUser.value.group_id
        ?? 0
    );
});

const isServiceUser = computed(() => {
    return Boolean(currentUser.value.is_sto)
        || Boolean(currentUser.value.is_service)
        || currentGroupId.value === 8
        || ['service', 'sto', 'sto_user'].includes(currentRole.value);
});

const isSpmUser = computed(() => {
    return Boolean(currentUser.value.is_spm)
        || currentGroupId.value === 9
        || [
            'spm',
            'parts',
            'parts_manager',
            'zapchastist',
            'запчастист',
        ].includes(currentRole.value);
});

const canViewSensitiveRegistryColumns = computed(() => {
    return !isServiceUser.value && !isSpmUser.value;
});
const currentTab = computed(() => route.name || 'requests');
const hasFinancialColumns = computed(() => {
    return ['applications', 'archive'].includes(currentTab.value);
});

const showFinancialColumns = computed(() => {
    return hasFinancialColumns.value
        && canViewSensitiveRegistryColumns.value;
});

const showFinanceStatusColumn = computed(() => {
    return currentTab.value === 'applications'
        && canViewSensitiveRegistryColumns.value;
});

const visibleTableColumnCount = computed(() => {
    // Основные колонки без «Согл/Опл» и без финансовой группы:
    // #, Дог, Статус, ID, МРК, Город, СК, СТО,
    // Юрист, № убытка, Клиент, Телефон, Авто, ГРЗ,
    // Дата, Тип, СТОА, Корзина, VIN.
    let count = 19;

    // Клиент и телефон скрываются для СТО и запчастиста.
    if (!canViewSensitiveRegistryColumns.value) {
        count -= 2;
    }

    // «Согл/Опл» показываем только в Направлениях
    // для сотрудников бэк-офиса.
    if (showFinanceStatusColumn.value) {
        count += 1;
    }

    // Сумма СК, З/Ч, Ремонт, Затраты,
    // Оплата СК, Оплата СТО, Остаток.
    if (showFinancialColumns.value) {
        count += 7;
    }

    return count;
});

const items = ref([]);
const loading = ref(false);
const pagination = ref({ current_page: 1, last_page: 1, total: 0 });
const isMobileFilterOpen = ref(false);
let timer = null;

// ==========================================
// 1. ФИЛЬТРЫ И СПРАВОЧНИКИ
// ==========================================
const STORAGE_KEY = 'mandarin_global_registry_filters';

const options = reactive({
    statuses: [],
    finance_statuses: [],
    employees: [],
    cities: [],
    branches: [],
    insurance_companies: [],
});

// Название сервиса
const getServiceName = (item) => {
    return item.service?.name || item.service_name || 'Прочее';
};

// Стиль бейджа сервиса с темой из БД
const getServiceBadgeStyle = (item) => {
    const bg = item.service?.bg_color || item.service_bg || '#e0f2fe';
    const text = item.service?.text_color || item.service_text || '#0369a1';

    return {
        backgroundColor: bg.startsWith('#') || bg.startsWith('rgb') ? bg : `#${bg}`,
        color: text.startsWith('#') || text.startsWith('rgb') ? text : `#${text}`,
        border: '1px solid rgba(0, 0, 0, 0.12)',
        fontWeight: '600',
    };
};

const getInitialFilters = () => ({
    id: '',
    status_ids: [],
    finance_status_ids: [],
    mrk_ids: [],
    city_ids: [],
    insurance_ids: [],
    branch_ids: [],
    ub_types: [],
    sto_name: '',
    ub_number: '',
    ClientName: '',
    ClientPhone: '',
    CarModel: '',
    gnz: '',
    vin: '',
});

const filters = reactive(getInitialFilters());

const loadSavedFilters = () => {
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            Object.assign(filters, getInitialFilters(), parsed);
        }
    } catch (e) {
        console.error('Ошибка чтения фильтров:', e);
    }
};

const saveFilters = () => {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(filters));
    } catch (e) {
        console.error('Ошибка сохранения фильтров:', e);
    }
};

const resetAllFilters = () => {
    Object.assign(filters, getInitialFilters());
    try {
        localStorage.removeItem(STORAGE_KEY);
    } catch (e) { }
    fetchItems(1);
};

const statusOptions = computed(() =>
    (options.statuses || []).map((s) => ({ value: s.id, label: s.name || `Статус #${s.id}` }))
);
const financeStatusOptions = computed(() =>
    (options.finance_statuses || []).map((f) => ({ value: f.id, label: f.name || `Фин. статус #${f.id}` }))
);
const employeeOptions = computed(() =>
    (options.employees || []).map((e) => ({ value: e.id, label: e.name || `Сотрудник #${e.id}` }))
);
const cityOptions = computed(() =>
    (options.cities || []).map((c) => ({ value: c.id, label: c.name || `Город #${c.id}` }))
);
const branchOptions = computed(() =>
    (options.branches || []).map((b) => ({ value: b.id, label: b.name || `Филиал #${b.id}` }))
);
const insuranceOptions = computed(() =>
    (options.insurance_companies || []).map((i) => ({ value: i.id, label: i.name || `СК #${i.id}` }))
);

const activeFiltersCount = computed(() => {
    let count = 0;
    if (filters.id) count++;
    if (filters.status_ids?.length) count += filters.status_ids.length;
    if (filters.finance_status_ids?.length) count += filters.finance_status_ids.length;
    if (filters.mrk_ids?.length) count += filters.mrk_ids.length;
    if (filters.city_ids?.length) count += filters.city_ids.length;
    if (filters.insurance_ids?.length) count += filters.insurance_ids.length;
    if (filters.branch_ids?.length) count += filters.branch_ids.length;
    if (filters.ub_types?.length) count += filters.ub_types.length;
    if (filters.sto_name) count++;
    if (filters.ub_number) count++;
    if (filters.ClientName) count++;
    if (filters.ClientPhone) count++;
    if (filters.CarModel) count++;
    if (filters.gnz) count++;
    if (filters.vin) count++;
    return count;
});

// ==========================================
// 2. ВСПОМОГАТЕЛЬНЫЕ ФУНКЦИИ (ДЛЯ ШАБЛОНА)
// ==========================================
const getFinanceStatusTitle = (item) => {
    if (!item) return '';
    const raw =
        item.finance_status_name ||
        item.finance_status?.name ||
        item.financeStatus?.name ||
        item.fin_status?.name ||
        item.FinStatusName ||
        item.soglas_title ||
        '';
    const trimmed = String(raw).trim();
    if (!trimmed || trimmed.toLowerCase() === 'не определен' || trimmed.toLowerCase() === 'не определено') {
        return '';
    }
    return trimmed;
};

const hasActiveFinanceStatus = (item) => {
    if (!item) return false;
    const finId = Number(
        item.finance_status_id ||
        item.finance_statuses_id ||
        item.id_finance_status ||
        item.finance_status?.id ||
        item.financeStatus?.id ||
        0
    );
    const title = getFinanceStatusTitle(item);
    if (!title) return false;
    if (finId === 1) return false;
    return true;
};

const isItemUrgent = (item) => {
    if (!item) return false;
    const isAppArchive = Number(item.id_status || item.status_id || item.status?.id || 0) === 25;
    const isAppOverdue = !isAppArchive && Boolean(item.app_timer?.is_overdue || item.is_overdue);
    const isAppUrgent = !isAppArchive && !isAppOverdue && Boolean(
        item.app_timer?.has_timer &&
        (item.app_timer?.is_day === 0 || item.app_timer?.is_day === false) &&
        Number(item.app_timer?.count_hour ?? item.count_hour ?? 0) > 0
    );

    const finTitle = getFinanceStatusTitle(item).toLowerCase();
    const isFinPaid = finTitle.includes('оплата получена') || finTitle.includes('оплачен');
    const isFinOverdue = !isFinPaid && Boolean(item.finance_timer?.is_overdue || item.soglas_overdue);
    const isFinUrgent = hasActiveFinanceStatus(item) && !isFinPaid && !isFinOverdue && Boolean(
        item.finance_timer?.has_timer &&
        (item.finance_timer?.is_day === 0 || item.finance_timer?.is_day === false) &&
        Number(item.finance_timer?.count_hour_f ?? item.count_hour_f ?? 0) > 0
    );

    return isAppUrgent || isFinUrgent;
};

const getRowBackgroundStyle = (item) => {
    if (!item) return {};
    const BLUE_COLOR = 'rgba(37, 99, 235, 0.14)';
    const GREEN_COLOR = 'rgba(22, 163, 74, 0.16)';
    const YELLOW_COLOR = 'rgba(234, 179, 8, 0.28)';
    const PASTEL_PINK = 'rgba(254, 226, 226, 0.45)';
    const OVERDUE_RED = 'rgba(248, 113, 113, 0.38)';

    const isAppArchive = Number(item.id_status || item.status_id || item.status?.id || 0) === 25;
    const isAppOverdue = !isAppArchive && Boolean(item.app_timer?.is_overdue || item.is_overdue);
    const isAppUrgent = !isAppArchive && !isAppOverdue && Boolean(
        item.app_timer?.has_timer && (item.app_timer?.is_day === 0 || item.app_timer?.is_day === false)
    );

    let appFill = isAppUrgent ? YELLOW_COLOR : BLUE_COLOR;
    let appBg = '';

    if (isAppArchive) {
        appBg = `linear-gradient(to right, ${GREEN_COLOR} 0%, ${GREEN_COLOR} 100%)`;
    } else if (isAppOverdue) {
        appBg = `linear-gradient(to right, ${OVERDUE_RED} 0%, ${OVERDUE_RED} 100%)`;
    } else {
        const appWidth = Math.min(100, Math.max(0, Number(item.app_timer?.percent ?? 0)));
        appBg = `linear-gradient(to right, ${appFill} 0%, ${appFill} ${appWidth}%, ${PASTEL_PINK} ${appWidth}%, ${PASTEL_PINK} 100%)`;
    }

    if (!hasActiveFinanceStatus(item)) {
        return { background: `${appBg} top / 100% 100% no-repeat` };
    }

    const finTitle = getFinanceStatusTitle(item).toLowerCase();
    const finId = Number(item.finance_status_id || item.finance_statuses_id || 0);
    const isFinPaid = finId === 7 || finTitle.includes('оплата получена') || finTitle.includes('оплачен');
    const isFinOverdue = !isFinPaid && Boolean(item.finance_timer?.is_overdue || item.soglas_overdue);
    const isFinUrgent = !isFinPaid && !isFinOverdue && Boolean(
        item.finance_timer?.has_timer && (item.finance_timer?.is_day === 0 || item.finance_timer?.is_day === false)
    );

    let finFill = isFinUrgent ? YELLOW_COLOR : GREEN_COLOR;
    let finBg = '';

    if (isFinPaid) {
        finBg = `linear-gradient(to right, ${GREEN_COLOR} 0%, ${GREEN_COLOR} 100%)`;
    } else if (isFinOverdue) {
        finBg = `linear-gradient(to right, ${OVERDUE_RED} 0%, ${OVERDUE_RED} 100%)`;
    } else {
        const finWidth = Math.min(100, Math.max(0, Number(item.finance_timer?.percent ?? 0)));
        finBg = `linear-gradient(to right, ${finFill} 0%, ${finFill} ${finWidth}%, ${PASTEL_PINK} ${finWidth}%, ${PASTEL_PINK} 100%)`;
    }

    return {
        background: `
      ${appBg} top / 100% 50% no-repeat,
      ${finBg} bottom / 100% 50% no-repeat
    `,
    };
};

const parseGnz = (raw) => {
    if (!raw) return { number: '', region: '' };
    let str = String(raw).trim().toUpperCase().replace(/\s+/g, '');
    const map = { A: 'А', B: 'В', E: 'Е', K: 'К', M: 'М', H: 'Н', O: 'О', P: 'Р', C: 'С', T: 'Т', Y: 'У', X: 'Х' };
    str = str.replace(/[ABEKMHOPCTYX]/g, (m) => map[m] || m);

    const match = str.match(/^([АВЕКМНОРСТУХ]\d{3}[АВЕКМНОРСТУХ]{2})(\d{2,3})$/);
    if (match) {
        const numPart = match[1];
        return {
            number: `${numPart[0]} ${numPart.slice(1, 4)} ${numPart.slice(4, 6)}`,
            region: match[2],
        };
    }
    return { number: String(raw).toUpperCase(), region: '' };
};

const formatDate = (val) => {
    if (!val) return '—';
    const d = new Date(val);
    return d.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit', year: 'numeric' });
};

const formatMoney = (val) => {
    const n = parseFloat(val) || 0;
    return n.toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

// ==========================================
// 3. ТУЛТИП
// ==========================================
const tooltip = ref({ visible: false, text: '', x: 0, y: 0 });

const handleCellMouseEnter = (event, fullText) => {
    const el = event.currentTarget;
    if (!el || !fullText) return;
    if (el.scrollWidth > el.clientWidth) {
        const rect = el.getBoundingClientRect();
        tooltip.value.text = String(fullText);
        let top = rect.top - 28;
        let left = rect.left + rect.width / 2;
        if (top < 10) top = rect.bottom + 6;
        tooltip.value.x = left;
        tooltip.value.y = top;
        tooltip.value.visible = true;
    }
};

const handleStatusMouseEnter = (event, item, type = 'app') => {
    const el = event.currentTarget;
    if (!el || !item) return;
    const rect = el.getBoundingClientRect();

    if (type === 'app') {
        const name = item.status?.name || item.StatusName || 'Статус';
        if (item.app_timer?.is_overdue || item.is_overdue) {
            tooltip.value.text = `${name}: просрочено`;
        } else if (item.app_timer?.display_text) {
            tooltip.value.text = `${name}: ${item.app_timer.display_text}`;
        } else {
            const isDay = item.app_timer?.is_day !== false && item.app_timer?.is_day !== 0;
            const unit = isDay ? 'дней' : 'часов';
            const count = item.app_timer?.count_hour ?? item.count_hour ?? 0;
            const max = item.app_timer?.max_hour ?? item.max_hour ?? 0;
            tooltip.value.text = max > 0 ? `${name}: ${count} из ${max} ${unit}` : `${name}: ${count} ${unit}`;
        }
    } else {
        const name = getFinanceStatusTitle(item) || 'Фин. статус';
        if (item.finance_timer?.is_overdue || item.soglas_overdue) {
            tooltip.value.text = `${name}: просрочено`;
        } else if (item.finance_timer?.display_text) {
            tooltip.value.text = `${name}: ${item.finance_timer.display_text}`;
        } else {
            const isDay = item.finance_timer?.is_day === true || item.finance_timer?.is_day === 1;
            const unit = isDay ? 'дней' : 'часов';
            const count = item.finance_timer?.count_hour_f ?? item.count_hour_f ?? 0;
            const max = item.finance_timer?.max_hour_f ?? item.max_hour_f ?? 0;
            tooltip.value.text = max > 0 ? `${name}: ${count} из ${max} ${unit}` : `${name}: ${count} ${unit}`;
        }
    }

    let top = rect.top - 28;
    if (top < 10) top = rect.bottom + 6;
    tooltip.value.x = rect.left + rect.width / 2;
    tooltip.value.y = top;
    tooltip.value.visible = true;
};

const handleCellMouseLeave = () => {
    tooltip.value.visible = false;
};

// ==========================================
// 4. ЗАГРУЗКА И ДЕЙСТВИЯ
// ==========================================
const fetchFilterOptions = async () => {
    try {
        const res = await axios.get('/api/applications/filters');
        if (res.data) {
            options.statuses = res.data.statuses || [];
            options.finance_statuses = res.data.finance_statuses || res.data.soglas_statuses || [];
            options.employees = res.data.employees || [];
            options.cities = res.data.cities || [];
            options.branches = res.data.branches || [];
            options.insurance_companies = res.data.insurance_companies || [];
        }
    } catch (err) {
        console.error('Ошибка загрузки фильтров:', err);
    }
};

const fetchItems = async (page = 1) => {
    loading.value = true;
    try {
        const params = {
            tab: currentTab.value,
            page,
            id: filters.id || undefined,
            status_ids: filters.status_ids.length ? filters.status_ids.join(',') : undefined,
            finance_status_ids: filters.finance_status_ids.length ? filters.finance_status_ids.join(',') : undefined,
            mrk_ids: filters.mrk_ids.length ? filters.mrk_ids.join(',') : undefined,
            city_ids: filters.city_ids.length ? filters.city_ids.join(',') : undefined,
            insurance_ids: filters.insurance_ids.length ? filters.insurance_ids.join(',') : undefined,
            branch_ids: filters.branch_ids.length ? filters.branch_ids.join(',') : undefined,
            ub_types: filters.ub_types.length ? filters.ub_types.join(',') : undefined,
            sto_name: filters.sto_name || undefined,
            ub_number: filters.ub_number || undefined,
            ClientName: filters.ClientName || undefined,
            ClientPhone: filters.ClientPhone || undefined,
            CarModel: filters.CarModel || undefined,
            gnz: filters.gnz || undefined,
            vin: filters.vin || undefined,
        };

        const res = await axios.get('/api/applications', { params });
        items.value = res.data.data || [];
        pagination.value = {
            current_page: res.data.current_page || 1,
            last_page: res.data.last_page || 1,
            total: res.data.total || 0,
        };
    } catch (err) {
        console.error('Ошибка загрузки списка дел:', err);
    } finally {
        loading.value = false;
    }
};

const debounceFetch = () => {
    clearTimeout(timer);
    timer = setTimeout(() => fetchItems(1), 350);
};

const applyMobileFilters = () => {
    isMobileFilterOpen.value = false;
    fetchItems(1);
};

const openApplication = (id) => {
    router.push({
        path: `/applications/${id}`,
        query: { from_tab: currentTab.value },
    });
};

const moveToTrash = async (item) => {
    if (confirm(`Переместить дело #${item.id} в корзину?`)) {
        await axios.put(`/api/applications/${item.id}`, { id_status: 27 });
        fetchItems(pagination.value.current_page);
    }
};

watch(filters, () => saveFilters(), { deep: true });

watch(
    () => route.name,
    () => {
        filters.status_ids = [];
        filters.finance_status_ids = [];
        saveFilters();
        fetchItems(1);
    }
);

onMounted(async () => {
    loadSavedFilters();
    await fetchFilterOptions();
    fetchItems(1);
});


const formatRegistryDate = (value) => {
    if (!value) return '—';

    const raw = String(value).substring(0, 10);
    const parts = raw.split('-');

    if (parts.length !== 3) return '—';

    return `${parts[2]}.${parts[1]}.${parts[0]}`;
};

const formatPercent = (value) => {
    if (value === null || value === undefined) {
        return '—';
    }

    return Number(value).toLocaleString('ru-RU', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};

const getRemainClass = (finance) => {
    if (!finance || finance.remains_percent === null) {
        return 'text-muted';
    }

    return Number(finance.remains_percent) < 40
        ? 'text-danger'
        : 'text-success';
};

const formatRegistryMoney = (value) => {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    const number = Number(value);

    if (!Number.isFinite(number)) {
        return '—';
    }

    return number.toLocaleString('ru-RU', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }) + ' р.';
};
</script>

<style scoped>
.applications-container,
.table-mandarin,
.table-mandarin th,
.table-mandarin td,
.table-mandarin input,
.table-mandarin select,
.table-mandarin button,
.table-mandarin span,
.table-mandarin div {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
    -webkit-font-smoothing: antialiased !important;
    text-rendering: optimizeLegibility !important;
}

.applications-container {
    display: flex;
    flex-direction: column;
    min-height: 100%;
    width: 100%;
    max-width: 100%;
    overflow: hidden;
}

/* ========================================================= */
/* ДЕСКТОП: ВЫДЕЛЕНИЕ МЕНЕЕ СУТОК                            */
/* ========================================================= */

/* 1. Первая ячейка номера '#' горит ярко-красным с белым текстом */
.urgent-cell-red {
    background-color: #dc2626 !important;
    color: #ffffff !important;
    font-weight: 800 !important;
    position: relative;
}

/* Пульсирующая точка тревоги внутри первой ячейки */
.urgent-cell-red::after {
    content: "";
    position: absolute;
    top: 2px;
    right: 2px;
    width: 5px;
    height: 5px;
    background-color: #fef08a;
    border-radius: 50%;
    animation: pulseAlarm 1s infinite alternate;
}

@keyframes pulseAlarm {
    0% {
        transform: scale(0.8);
        opacity: 0.6;
    }

    100% {
        transform: scale(1.4);
        opacity: 1;
    }
}

/* 2. Анимированные бегущие полосы по всей строке при < 24ч */
.data-row.row-urgent {
    position: relative;
}

.data-row.row-urgent::before {
    content: "";
    position: absolute;
    inset: 0;
    pointer-events: none;
    background-image: repeating-linear-gradient(-45deg,
            rgba(245, 158, 11, 0.12),
            rgba(245, 158, 11, 0.12) 10px,
            transparent 10px,
            transparent 20px);
    background-size: 28px 28px;
    animation: moveStripes 1.5s linear infinite;
    z-index: 1;
}

@keyframes moveStripes {
    0% {
        background-position: 0 0;
    }

    100% {
        background-position: 28px 0;
    }
}

/* ========================================================= */
/* МОБИЛЬНАЯ КАРТОЧКА: ВЫДЕЛЕНИЕ МЕНЕЕ СУТОК                 */
/* ========================================================= */

.mob-deal-card.mob-row-urgent {
    border-left: 6px solid #dc2626 !important;
    /* Ярко-красная вертикальная полоса */
    box-shadow: 0 0 0 1px #dc2626, 0 2px 8px rgba(220, 38, 38, 0.25) !important;
}

/* Бейдж срочности внутри мобильной карточки */
.mob-urgent-badge {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    background-color: #fee2e2;
    color: #b91c1c;
    border: 1px solid #fca5a5;
    border-radius: 4px;
    padding: 1px 5px;
    font-size: 0.62rem;
    font-weight: 800;
    letter-spacing: 0.3px;
    animation: pulseBadge 1.2s ease-in-out infinite;
}

@keyframes pulseBadge {

    0%,
    100% {
        transform: scale(1);
    }

    50% {
        transform: scale(1.04);
    }
}

.applications-table-wrapper {
    display: block;
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
}

.applications-table-wrapper.fit-screen {
    overflow-x: hidden !important;
}

.table-mandarin {
    table-layout: fixed !important;
    width: max-content;
    min-width: 100%;
    border-collapse: collapse !important;
    border: 1px solid #000000 !important;
    letter-spacing: -0.01em;
}

.table-mandarin.table-fit {
    width: 100% !important;
    max-width: 100% !important;
}

.table-mandarin thead .header-blue th {
    background-color: #299bd1 !important;
    color: #ffffff !important;
    font-size: 0.70rem !important;
    font-weight: 600 !important;
    text-align: center;
    padding: 4px 2px !important;
    border: 1px solid #000000 !important;
    white-space: nowrap;
}

.table-mandarin thead .header-filters th {
    background-color: #299bd1 !important;
    padding: 2px 2px !important;
    border: 1px solid #000000 !important;
}

:deep(.form-control-table),
.form-control-table {
    width: 100%;
    font-size: 0.68rem !important;
    padding: 1px 3px !important;
    height: 20px !important;
    line-height: 1.2;
    border: 1px solid #000000;
    border-radius: 2px;
    background-color: #ffffff;
    outline: none;
}

.table-mandarin td {
    padding: 2px 3px !important;
    font-size: 0.70rem !important;
    line-height: 1.2;
    border: 1px solid #000000 !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    color: #1e293b;
    background-color: transparent !important;
}

.data-row {
    cursor: pointer;
    transition: filter 0.12s ease;
}

.data-row td.col-fin,
.data-row td.col-fin-wide {
    padding: 2px 3px !important;
    line-height: 1.05 !important;
    white-space: nowrap !important;
}

.data-row:hover {
    filter: brightness(0.95);
}

.cell-truncate {
    display: block !important;
    width: 100% !important;
    min-width: 0 !important;
    max-width: 100% !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    white-space: nowrap !important;
}

/* Красный индикатор в первой ячейке # для срочных дел */
.urgent-cell-red {
    background-color: #dc2626 !important;
    color: #ffffff !important;
    font-weight: 800 !important;
}

.status-compact-pill {
    display: block;
    width: 100%;
    font-size: 0.64rem !important;
    font-weight: 600;
    padding: 1px 3px;
    border-radius: 2px;
    line-height: 1.2;
    text-align: center;
    border: 1px solid #000000;
    cursor: pointer;
}

.col-num {
    width: 24px;
    min-width: 24px;
    max-width: 24px;
}

.col-dog {
    width: 28px;
    min-width: 28px;
    max-width: 28px;
}

.col-status {
    width: 92px;
    min-width: 85px;
    max-width: 100px;
}

.col-soglas {
    width: 92px;
    min-width: 85px;
    max-width: 100px;
}

.col-id {
    width: 44px;
    min-width: 44px;
    max-width: 50px;
}

.col-mrk {
    width: 75px;
    min-width: 70px;
    max-width: 90px;
}

.col-city {
    width: 75px;
    min-width: 70px;
    max-width: 85px;
}

.col-sk {
    width: 68px;
    min-width: 65px;
    max-width: 75px;
}

.col-sto {
    width: 110px !important;
    min-width: 100px !important;
    max-width: 130px !important;
    padding: 2px 4px !important;
}

.col-lawyer {
    width: 65px;
    min-width: 55px;
    max-width: 80px;
}

.col-ub {
    width: 95px;
    min-width: 85px;
    max-width: 110px;
}

.col-client {
    width: 105px;
    min-width: 95px;
    max-width: 130px;
}

.col-phone {
    width: 122px !important;
    min-width: 122px !important;
    max-width: 130px !important;
    white-space: nowrap !important;
}

.col-car {
    width: 95px;
    min-width: 85px;
    max-width: 115px;
}

.col-gnz {
    width: 90px !important;
    min-width: 90px !important;
    max-width: 96px !important;
    white-space: nowrap !important;
}

.col-date {
    width: 60px;
    min-width: 55px;
    max-width: 65px;
}

.col-type {
    width: 55px;
    min-width: 50px;
    max-width: 65px;
}

.col-stoa {
    width: 95px;
    min-width: 85px;
    max-width: 120px;
}

.col-fin {
    width: 78px;
    min-width: 75px;
    max-width: 85px;
}

.col-fin-wide {
    width: 95px;
    min-width: 90px;
    max-width: 110px;
}

.col-trash {
    width: 24px;
    min-width: 24px;
    max-width: 26px;
}

.col-vin {
    width: 110px;
    min-width: 100px;
    max-width: 130px;
}

.dog-badge {
    display: inline-block;
    font-size: 0.60rem !important;
    font-weight: 700;
    padding: 0 4px;
    border-radius: 3px;
    color: #ffffff;
    border: 1px solid #000000;
    line-height: 1.2;
}

.dog-yes {
    background-color: #16a34a;
}

.dog-no {
    background-color: #dc2626;
}

.badge-sk {
    font-size: 0.63rem !important;
    font-weight: 700;
    padding: 1px 4px;
    background-color: #fce7f3;
    color: #be185d;
    border-radius: 3px;
    border: 1px solid #000000;
    line-height: 1.2;
}

/* Стили бейджа автосервиса */
.badge-sto {
    display: inline-block !important;
    max-width: 100% !important;
    width: auto !important;
    font-size: 0.68rem !important;
    font-weight: 600 !important;
    line-height: 1.25 !important;
    padding: 2px 6px !important;
    border-radius: 4px !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    /* Добавляет аккуратное троеточие ... вместо среза буквы */
    vertical-align: middle !important;
    box-sizing: border-box !important;
}

.mob-filter-btn {
    height: 31px;
    font-size: 0.75rem;
}

/* ГОСНОМЕР РФ В ДЕСКТОПНОЙ ТАБЛИЦЕ */
.plate-ru-container {
    display: flex;
    justify-content: center;
    align-items: center;
    width: 100%;
}

.plate-ru {
    display: inline-flex;
    align-items: center;
    background-color: #ffffff;
    color: #111827;
    border: 1.5px solid #1f2937;
    border-radius: 3px;
    height: 20px;
    padding: 0 3px;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.12);
    user-select: none;
    line-height: 1;
    flex-shrink: 0;
    white-space: nowrap;
}

.plate-number {
    font-size: 0.70rem;
    font-weight: 800;
    letter-spacing: 0.4px;
    padding: 0 3px 0 1px;
    text-transform: uppercase;
    color: #000000;
    white-space: nowrap;
}

.plate-region-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    border-left: 1px solid #1f2937;
    padding-left: 2px;
    padding-right: 1px;
    height: 100%;
    min-width: 18px;
}

.plate-region {
    font-size: 0.60rem;
    font-weight: 800;
    line-height: 1;
    color: #000000;
    letter-spacing: -0.2px;
}

.plate-flag-row {
    display: flex;
    align-items: center;
    gap: 1.5px;
    line-height: 1;
    margin-top: 0.5px;
}

.plate-rus-text {
    font-size: 0.38rem;
    font-weight: 800;
    line-height: 1;
    color: #000000;
    transform: scale(0.9);
}

.plate-flag {
    display: flex;
    flex-direction: column;
    width: 6px;
    height: 4px;
    border: 0.5px solid #94a3b8;
    border-radius: 0.5px;
    overflow: hidden;
}

.plate-flag .flag-white {
    background-color: #ffffff;
    height: 1.33px;
    width: 100%;
}

.plate-flag .flag-blue {
    background-color: #0039a6;
    height: 1.33px;
    width: 100%;
}

.plate-flag .flag-red {
    background-color: #d52b1e;
    height: 1.33px;
    width: 100%;
}

.badge-sto {
    font-size: 0.68rem !important;
    padding: 1px 6px !important;
    border-radius: 4px !important;
    display: inline-block;
    max-width: 90px;
    line-height: 1.25;
    white-space: nowrap;
    letter-spacing: 0.2px;
}

/* Компактная высота строк реестра */
.table-mandarin tbody tr.data-row,
.table-mandarin tbody tr.data-row td {
    height: 30px !important;
    min-height: 30px !important;
    padding-top: 2px !important;
    padding-bottom: 2px !important;
    line-height: 1.05 !important;
    vertical-align: middle !important;
}

/* Финансовые ячейки не должны растягивать строку переносом текста */
.table-mandarin td.col-fin,
.table-mandarin td.col-fin-wide {
    height: 30px !important;
    padding-left: 3px !important;
    padding-right: 3px !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    vertical-align: middle !important;
}

/* Остатку даём немного больше места */
.table-mandarin th.col-fin-wide,
.table-mandarin td.col-fin-wide {
    width: 135px !important;
    min-width: 135px !important;
    max-width: 135px !important;
}

/* Остальные финансовые колонки компактнее */
.table-mandarin th.col-fin,
.table-mandarin td.col-fin {
    width: 88px !important;
    min-width: 88px !important;
    max-width: 88px !important;
}

/* Содержимое ячейки остаётся в одну строку */
.table-mandarin td.col-fin .cell-truncate,
.table-mandarin td.col-fin-wide .cell-truncate {
    display: block;
    width: 100%;
    overflow: hidden;
    white-space: nowrap !important;
    text-overflow: ellipsis;
    line-height: 1.05 !important;
    font-size: 0.68rem;
}

/* Сумма остатка */
.table-mandarin td.col-fin-wide .registry-remains-value {
    display: inline-flex;
    align-items: baseline;
    justify-content: flex-end;
    gap: 3px;
    width: 100%;
    white-space: nowrap !important;
    font-size: 0.68rem;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}

.table-mandarin td.col-fin-wide .registry-remains-amount {
    font-weight: 700;
}

.table-mandarin td.col-fin-wide .registry-remains-percent {
    color: #64748b;
    font-size: 0.60rem;
    font-weight: 600;
}

.table-mandarin th.col-id,
.table-mandarin td.col-id {
    width: 78px;
    min-width: 78px;
    max-width: 78px;
}

.registry-id-with-chat {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    width: 100%;
}

.registry-chat-unread {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    flex-shrink: 0;
    padding: 0 4px;
    border: 0;
    border-radius: 999px;
    background: #16a34a;
    color: #fff;
    font-size: 9px;
    font-weight: 700;
    line-height: 1;
    cursor: pointer;
}

.registry-mobile-chat {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 7px;
    width: 100%;
    min-height: 36px;
    padding: 6px 10px;
    border: 1px solid #bbf7d0;
    border-radius: 8px;
    background: #f0fdf4;
    color: #166534;
    font-size: 11px;
    cursor: pointer;
}
</style>