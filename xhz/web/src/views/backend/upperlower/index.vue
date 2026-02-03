<template>
    <div class="default-main ba-table-box">
        <!-- 视图切换按钮 -->
        <div class="view-switcher">
            <el-radio-group v-model="viewMode" size="default" @change="handleViewModeChange">
                <el-radio-button value="desktop">
                    <Icon name="el-icon-Monitor" />
                    <span class="switcher-text">电脑端</span>
                </el-radio-button>
                <el-radio-button value="mobile">
                    <Icon name="el-icon-Menu" />
                    <span class="switcher-text">手机端</span>
                </el-radio-button>
            </el-radio-group>
            <div class="view-indicator" :class="viewMode">
                <el-tag :type="viewMode === 'mobile' ? 'success' : 'info'" size="small">
                    {{ viewMode === 'mobile' ? '手机端模式' : '电脑端模式' }}
                </el-tag>
            </div>
        </div>
        
        <!-- 操作区域：会员上下分和代理上下分 -->
        <el-row :gutter="20" :class="{ 'mobile-view': viewMode === 'mobile' }">
            <!-- 会员上下分 -->
            <el-col :xs="24" :sm="24" :md="viewMode === 'mobile' ? 24 : 12" :lg="viewMode === 'mobile' ? 24 : 12" :xl="viewMode === 'mobile' ? 24 : 12">
                <el-card shadow="never" class="operation-card">
                    <template #header>
                        <div class="card-header">
                            <span class="card-title">会员上下分</span>
                            <el-button text type="primary" size="small" @click="loadUserList" :loading="userListLoading">
                                <Icon name="el-icon-Refresh" />
                                刷新
                            </el-button>
                        </div>
                    </template>
                    <div class="operation-buttons">
                        <el-button 
                            type="primary" 
                            :size="(isMobile || viewMode === 'mobile') ? 'default' : 'large'" 
                            @click="openAddUserDialog" 
                            class="operation-btn"
                        >
                            <Icon name="el-icon-UserFilled" />
                            <span>新增会员</span>
                        </el-button>
                        <el-button 
                            type="success" 
                            :size="(isMobile || viewMode === 'mobile') ? 'default' : 'large'" 
                            @click="openUserUpperDialog" 
                            class="operation-btn"
                        >
                            <Icon name="el-icon-Plus" />
                            <span>上分</span>
                        </el-button>
                        <el-button 
                            type="warning" 
                            :size="(isMobile || viewMode === 'mobile') ? 'default' : 'large'" 
                            @click="openUserLowerDialog" 
                            class="operation-btn"
                        >
                            <Icon name="el-icon-Minus" />
                            <span>下分</span>
                        </el-button>
                    </div>
                    
                    <!-- 会员统计信息 -->
                    <div class="stats-info" v-loading="statsLoading">
                        <div class="stat-item">
                            <span class="stat-label">今日输赢：</span>
                            <span class="stat-value" :class="parseFloat(userStats.today_win_lose) >= 0 ? 'positive' : 'negative'">
                                {{ parseFloat(userStats.today_win_lose) >= 0 ? '+' : '' }}¥{{ userStats.today_win_lose }}
                            </span>
                            </div>
                        <div class="stat-item">
                            <span class="stat-label">总积分余额：</span>
                            <span class="stat-value">¥{{ userStats.total_balance }}</span>
                                </div>
                        <div class="stat-item">
                            <span class="stat-label">上局输赢结果：</span>
                            <span class="stat-value" :class="parseFloat(userStats.last_issue_win_lose) >= 0 ? 'positive' : 'negative'">
                                {{ parseFloat(userStats.last_issue_win_lose) >= 0 ? '+' : '' }}¥{{ userStats.last_issue_win_lose }}
                            </span>
                            </div>
                        <div class="stat-item">
                            <span class="stat-label">当局未结算金额：</span>
                            <span class="stat-value">¥{{ userStats.current_issue_unsettled }}</span>
                        </div>
                    </div>
                    
                    <!-- 会员列表 -->
                    <div class="balance-list" v-loading="userListLoading">
                        <div class="list-header">
                            <span>会员列表（余额）</span>
                            <el-input
                                v-model="mainUserSearchKeyword"
                                placeholder="搜索会员"
                                size="small"
                                clearable
                                :style="{ width: (isMobile || viewMode === 'mobile') ? '120px' : '150px' }"
                            >
                                <template #prefix>
                                    <Icon name="el-icon-Search" />
                                </template>
                            </el-input>
                </div>
                        <div class="list-content">
                            <div
                                v-for="user in filteredUserListMain"
                                :key="user?.id || Math.random()"
                                class="balance-item"
                            >
                                <div class="balance-info">
                                    <div class="balance-name">{{ user?.nickname || user?.username || '未知' }}</div>
                                    <div class="balance-meta">ID: {{ user?.id || '-' }}</div>
                                </div>
                                <div class="balance-amount">
                                    ¥{{ ((user?.money || 0) / 100).toFixed(2) }}
                                </div>
                            </div>
                            <div v-if="!userListLoading && filteredUserListMain.length === 0" class="empty-tip">
                                暂无会员数据
                            </div>
                        </div>
                    </div>
                </el-card>
            </el-col>

            <!-- 代理上下分 -->
            <el-col :xs="24" :sm="24" :md="viewMode === 'mobile' ? 24 : 12" :lg="viewMode === 'mobile' ? 24 : 12" :xl="viewMode === 'mobile' ? 24 : 12">
                <el-card shadow="never" class="operation-card">
                    <template #header>
                        <div class="card-header">
                            <span class="card-title">代理上下分</span>
                            <el-button text type="primary" size="small" @click="loadAgentList" :loading="agentListLoading">
                                <Icon name="el-icon-Refresh" />
                                刷新
                            </el-button>
                        </div>
                    </template>
                    <div class="operation-buttons">
                        <el-button 
                            type="primary" 
                            :size="(isMobile || viewMode === 'mobile') ? 'default' : 'large'" 
                            @click="openAddAgentDialog" 
                            class="operation-btn"
                        >
                            <Icon name="el-icon-UserFilled" />
                            <span>新增代理</span>
                        </el-button>
                        <el-button 
                            type="success" 
                            :size="(isMobile || viewMode === 'mobile') ? 'default' : 'large'" 
                            @click="openAgentUpperDialog" 
                            class="operation-btn"
                        >
                            <Icon name="el-icon-Plus" />
                            <span>上分</span>
                        </el-button>
                        <el-button 
                            type="warning" 
                            :size="(isMobile || viewMode === 'mobile') ? 'default' : 'large'" 
                            @click="openAgentLowerDialog" 
                            class="operation-btn"
                        >
                            <Icon name="el-icon-Minus" />
                            <span>下分</span>
                        </el-button>
                    </div>
                    
                    <!-- 代理统计信息 -->
                    <div class="stats-info" v-loading="statsLoading">
                        <div class="stat-item">
                            <span class="stat-label">今日上分：</span>
                            <span class="stat-value positive">+¥{{ agentStats.today_upper }}</span>
                            </div>
                        <div class="stat-item">
                            <span class="stat-label">今日下分：</span>
                            <span class="stat-value negative">-¥{{ agentStats.today_lower }}</span>
                                </div>
                        <div class="stat-item">
                            <span class="stat-label">今日上下分落差：</span>
                            <span class="stat-value" :class="parseFloat(agentStats.today_diff) >= 0 ? 'positive' : 'negative'">
                                {{ parseFloat(agentStats.today_diff) >= 0 ? '+' : '' }}¥{{ agentStats.today_diff }}
                            </span>
                            </div>
                        <div class="stat-item">
                            <span class="stat-label">总余额：</span>
                            <span class="stat-value">¥{{ agentStats.total_balance }}</span>
                        </div>
                    </div>
                    
                    <!-- 代理列表 -->
                    <div class="balance-list" v-loading="agentListLoading">
                        <div class="list-header">
                            <span>代理列表（余额）</span>
                            <el-input
                                v-model="mainAgentSearchKeyword"
                                placeholder="搜索代理"
                                size="small"
                                clearable
                                :style="{ width: (isMobile || viewMode === 'mobile') ? '120px' : '150px' }"
                            >
                                <template #prefix>
                                    <Icon name="el-icon-Search" />
                                </template>
                            </el-input>
                </div>
                        <div class="list-content">
                            <div
                                v-for="agent in filteredAgentListMain"
                                :key="agent?.id || Math.random()"
                                class="balance-item"
                            >
                                <div class="balance-info" @contextmenu.prevent="showAgentContextMenu($event, agent)">
                                    <div class="balance-name" @click="showAgentDeleteMenu($event, agent)">
                                        {{ agent?.nickname || agent?.username || '未知' }}
            </div>
                                    <div class="balance-meta">{{ agent?.level_text || '' }} | ID: {{ agent?.id || '-' }}</div>
        </div>
                                <div class="balance-amount">
                                    ¥{{ parseFloat(agent?.money || 0).toFixed(2) }}
                                </div>
                            </div>
                            <div v-if="!agentListLoading && filteredAgentListMain.length === 0" class="empty-tip">
                                暂无代理数据
                            </div>
                        </div>
                    </div>
                </el-card>
            </el-col>
        </el-row>

        <!-- 会员上分弹窗 -->
        <el-dialog 
            v-model="userUpperDialog" 
            title="给会员上分" 
            :width="(isMobile || viewMode === 'mobile') ? '95%' : '600px'"
            :fullscreen="isMobile || viewMode === 'mobile'"
            @opened="loadUserList"
        >
            <div class="dialog-content">
                <!-- 搜索框 -->
                <el-input
                    v-model="userSearchKeyword"
                    placeholder="搜索会员用户名/昵称"
                    clearable
                    style="margin-bottom: 15px"
                >
                    <template #prefix>
                        <Icon name="el-icon-Search" />
                    </template>
                </el-input>
                
                <!-- 会员列表 -->
                <div class="user-list" v-loading="userListLoading">
                    <div
                        v-for="user in filteredUserList"
                        :key="user?.id || Math.random()"
                        class="list-item"
                        :class="{ active: userUpperForm.user_id === user?.id }"
                        @click="selectUser(user?.id, 'upper')"
                    >
                        <div class="item-info">
                            <div class="item-name">{{ user?.nickname || user?.username || '未知' }}</div>
                            <div class="item-meta">ID: {{ user?.id || '-' }} | 余额: ¥{{ parseFloat(user?.money || 0).toFixed(2) }}</div>
                        </div>
                        <Icon v-if="userUpperForm.user_id === user?.id" name="el-icon-Check" class="check-icon" />
                    </div>
                    <div v-if="!userListLoading && filteredUserList.length === 0" class="empty-tip">
                        暂无会员数据
                    </div>
                </div>

                <!-- 金额输入 -->
                <el-form-item label="上分金额" style="margin-top: 20px" required>
                    <el-input-number
                        v-model="userUpperForm.money"
                        :min="0.01"
                        :max="9999999"
                        :precision="2"
                        style="width: 100%"
                        placeholder="请输入金额"
                    />
                </el-form-item>
    </div>
            <template #footer>
                <el-button @click="userUpperDialog = false">取消</el-button>
                <el-button type="primary" @click="doUserUpper" :loading="userUpperLoading" :disabled="!userUpperForm.user_id">确认上分</el-button>
            </template>
        </el-dialog>

        <!-- 会员下分弹窗 -->
        <el-dialog 
            v-model="userLowerDialog" 
            title="给会员下分" 
            :width="(isMobile || viewMode === 'mobile') ? '95%' : '600px'"
            :fullscreen="isMobile || viewMode === 'mobile'"
            @opened="loadUserList"
        >
            <div class="dialog-content">
                <!-- 搜索框 -->
                <el-input
                    v-model="userSearchKeyword"
                    placeholder="搜索会员用户名/昵称"
                    clearable
                    style="margin-bottom: 15px"
                >
                    <template #prefix>
                        <Icon name="el-icon-Search" />
                    </template>
                </el-input>
                
                <!-- 会员列表 -->
                <div class="user-list" v-loading="userListLoading">
                    <div
                        v-for="user in filteredUserList"
                        :key="user?.id || Math.random()"
                        class="list-item"
                        :class="{ active: userLowerForm.user_id === user?.id }"
                        @click="selectUser(user?.id, 'lower')"
                    >
                        <div class="item-info">
                            <div class="item-name">{{ user?.nickname || user?.username || '未知' }}</div>
                            <div class="item-meta">ID: {{ user?.id || '-' }} | 余额: ¥{{ parseFloat(user?.money || 0).toFixed(2) }}</div>
                        </div>
                        <Icon v-if="userLowerForm.user_id === user?.id" name="el-icon-Check" class="check-icon" />
                    </div>
                    <div v-if="!userListLoading && filteredUserList.length === 0" class="empty-tip">
                        暂无会员数据
                    </div>
                </div>
                
                <!-- 金额输入 -->
                <el-form-item label="下分金额" style="margin-top: 20px" required>
                    <el-input-number
                        v-model="userLowerForm.money"
                        :min="0.01"
                        :max="9999999"
                        :precision="2"
                        style="width: 100%"
                        placeholder="请输入金额"
                    />
                </el-form-item>
            </div>
            <template #footer>
                <el-button @click="userLowerDialog = false">取消</el-button>
                <el-button type="warning" @click="doUserLower" :loading="userLowerLoading" :disabled="!userLowerForm.user_id">确认下分</el-button>
            </template>
        </el-dialog>

        <!-- 代理上分弹窗 -->
        <el-dialog 
            v-model="agentUpperDialog" 
            title="给代理上分" 
            :width="(isMobile || viewMode === 'mobile') ? '95%' : '600px'"
            :fullscreen="isMobile || viewMode === 'mobile'"
            @opened="loadAgentList"
        >
            <div class="dialog-content">
                <!-- 搜索框 -->
                <el-input
                    v-model="agentSearchKeyword"
                    placeholder="搜索代理用户名/昵称"
                    clearable
                    style="margin-bottom: 15px"
                >
                    <template #prefix>
                        <Icon name="el-icon-Search" />
                    </template>
                </el-input>
                
                <!-- 代理列表 -->
                <div class="user-list" v-loading="agentListLoading">
                    <div
                        v-for="agent in filteredAgentList"
                        :key="agent?.id || Math.random()"
                        class="list-item"
                        :class="{ active: agentUpperForm.admin_id === agent?.id }"
                        @click="selectAgent(agent?.id, 'upper')"
                    >
                        <div class="item-info">
                            <div class="item-name">{{ agent?.nickname || agent?.username || '未知' }}</div>
                            <div class="item-meta">{{ agent?.level_text || '' }} | 余额: ¥{{ parseFloat(agent?.money || 0).toFixed(2) }}</div>
                        </div>
                        <Icon v-if="agentUpperForm.admin_id === agent?.id" name="el-icon-Check" class="check-icon" />
                    </div>
                    <div v-if="!agentListLoading && filteredAgentList.length === 0" class="empty-tip">
                        暂无代理数据
                    </div>
                </div>
                
                <!-- 金额输入 -->
                <el-form-item label="上分金额" style="margin-top: 20px" required>
                    <el-input-number
                        v-model="agentUpperForm.money"
                        :min="0.01"
                        :max="9999999"
                        :precision="2"
                        style="width: 100%"
                        placeholder="请输入金额"
                    />
                </el-form-item>
            </div>
            <template #footer>
                <el-button @click="agentUpperDialog = false">取消</el-button>
                <el-button type="primary" @click="doAgentUpper" :loading="agentUpperLoading" :disabled="!agentUpperForm.admin_id">确认上分</el-button>
            </template>
        </el-dialog>

        <!-- 代理下分弹窗 -->
        <el-dialog 
            v-model="agentLowerDialog" 
            title="给代理下分" 
            :width="(isMobile || viewMode === 'mobile') ? '95%' : '600px'"
            :fullscreen="isMobile || viewMode === 'mobile'"
            @opened="loadAgentList"
        >
            <div class="dialog-content">
                <!-- 搜索框 -->
                <el-input
                    v-model="agentSearchKeyword"
                    placeholder="搜索代理用户名/昵称"
                    clearable
                    style="margin-bottom: 15px"
                >
                    <template #prefix>
                        <Icon name="el-icon-Search" />
                    </template>
                </el-input>
                
                <!-- 代理列表 -->
                <div class="user-list" v-loading="agentListLoading">
                    <div
                        v-for="agent in filteredAgentList"
                        :key="agent?.id || Math.random()"
                        class="list-item"
                        :class="{ active: agentLowerForm.admin_id === agent?.id }"
                        @click="selectAgent(agent?.id, 'lower')"
                    >
                        <div class="item-info">
                            <div class="item-name">{{ agent?.nickname || agent?.username || '未知' }}</div>
                            <div class="item-meta">{{ agent?.level_text || '' }} | 余额: ¥{{ parseFloat(agent?.money || 0).toFixed(2) }}</div>
                        </div>
                        <Icon v-if="agentLowerForm.admin_id === agent?.id" name="el-icon-Check" class="check-icon" />
                    </div>
                    <div v-if="!agentListLoading && filteredAgentList.length === 0" class="empty-tip">
                        暂无代理数据
            </div>
        </div>

                <!-- 金额输入 -->
                <el-form-item label="下分金额" style="margin-top: 20px" required>
                    <el-input-number
                        v-model="agentLowerForm.money"
                        :min="0.01"
                        :max="9999999"
                        :precision="2"
                        style="width: 100%"
                        placeholder="请输入金额"
                    />
                </el-form-item>
            </div>
            <template #footer>
                <el-button @click="agentLowerDialog = false">取消</el-button>
                <el-button type="warning" @click="doAgentLower" :loading="agentLowerLoading" :disabled="!agentLowerForm.admin_id">确认下分</el-button>
            </template>
        </el-dialog>

        <!-- 新增会员弹窗 -->
        <el-dialog 
            v-model="addUserDialog" 
            title="新增会员" 
            :width="(isMobile || viewMode === 'mobile') ? '95%' : '600px'"
            :fullscreen="isMobile || viewMode === 'mobile'"
        >
            <el-form :model="addUserForm" label-width="100px" ref="addUserFormRef">
                <el-form-item label="用户名" required>
                    <el-input v-model="addUserForm.username" placeholder="请输入用户名" />
                </el-form-item>
                <el-form-item label="昵称">
                    <el-input v-model="addUserForm.nickname" placeholder="请输入昵称" />
                </el-form-item>
                <el-form-item label="密码" required>
                    <el-input v-model="addUserForm.password" type="password" placeholder="请输入密码" show-password />
                </el-form-item>
                <el-form-item label="手机号">
                    <el-input v-model="addUserForm.mobile" placeholder="请输入手机号" />
                </el-form-item>
                <el-form-item label="邮箱">
                    <el-input v-model="addUserForm.email" placeholder="请输入邮箱" />
                </el-form-item>
                <el-form-item label="状态">
                    <el-radio-group v-model="addUserForm.status">
                        <el-radio value="enable">启用</el-radio>
                        <el-radio value="disable">禁用</el-radio>
                    </el-radio-group>
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="addUserDialog = false">取消</el-button>
                <el-button type="primary" @click="doAddUser" :loading="addUserLoading">确认新增</el-button>
            </template>
        </el-dialog>

        <!-- 新增代理弹窗 -->
        <el-dialog 
            v-model="addAgentDialog" 
            title="新增代理" 
            :width="(isMobile || viewMode === 'mobile') ? '95%' : '600px'"
            :fullscreen="isMobile || viewMode === 'mobile'"
        >
            <el-form :model="addAgentForm" label-width="100px" ref="addAgentFormRef">
                <el-form-item label="用户名" required>
                    <el-input v-model="addAgentForm.username" placeholder="请输入用户名" />
                </el-form-item>
                <el-form-item label="昵称">
                    <el-input v-model="addAgentForm.nickname" placeholder="请输入昵称" />
                </el-form-item>
                <el-form-item label="密码" required>
                    <el-input v-model="addAgentForm.password" type="password" placeholder="请输入密码" show-password />
                </el-form-item>
                <el-form-item label="手机号">
                    <el-input v-model="addAgentForm.mobile" placeholder="请输入手机号" />
                </el-form-item>
                <el-form-item label="邮箱">
                    <el-input v-model="addAgentForm.email" placeholder="请输入邮箱" />
                </el-form-item>
                <el-form-item label="代理级别" required>
                    <el-select v-model="addAgentForm.group_arr" placeholder="请选择代理级别" style="width: 100%">
                        <el-option label="一级代理" :value="[5]" />
                        <el-option label="二级代理" :value="[6]" />
                        <el-option label="三级代理" :value="[7]" />
                    </el-select>
                </el-form-item>
                <el-form-item label="状态">
                    <el-radio-group v-model="addAgentForm.status">
                        <el-radio value="enable">启用</el-radio>
                        <el-radio value="disable">禁用</el-radio>
                    </el-radio-group>
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="addAgentDialog = false">取消</el-button>
                <el-button type="primary" @click="doAddAgent" :loading="addAgentLoading">确认新增</el-button>
            </template>
        </el-dialog>

        <!-- 会员菜单（删除或复制链接） -->
        <div 
            v-if="userMenuVisible" 
            class="delete-menu" 
            :style="userMenuStyle"
            @click.stop
        >
            <div v-if="isSuperAdmin" class="delete-menu-item" @click="handleUserDeleteCommand(currentUserMenu)">
                <Icon name="el-icon-Delete" />
                删除会员
            </div>
            <div v-if="!isSuperAdmin" class="delete-menu-item" style="color: #409eff;" @click="handleCopyUserLink(currentUserMenu)">
                <Icon name="el-icon-CopyDocument" />
                复制链接
            </div>
        </div>

        <div 
            v-if="agentDeleteMenuVisible" 
            class="delete-menu" 
            :style="agentDeleteMenuStyle"
            @click.stop
        >
            <div class="delete-menu-item" @click="handleAgentDeleteCommand(currentDeleteAgent)">
                <Icon name="el-icon-Delete" />
                删除代理
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import createAxios from '/@/utils/axios'
import Icon from '/@/components/icon/index.vue'
import { useAdminInfo } from '/@/stores/adminInfo'

defineOptions({
    name: 'upperlower',
})

// 获取管理员信息
const adminInfo = useAdminInfo()
const isSuperAdmin = computed(() => adminInfo.super)

// 响应式检测
const isMobile = ref(false)
const isTablet = ref(false)
const viewMode = ref<'desktop' | 'mobile'>('desktop') // 视图模式：desktop=电脑端, mobile=手机端

const checkDevice = () => {
    const width = window.innerWidth
    // 只有在自动模式下才根据屏幕宽度判断
    if (viewMode.value === 'desktop') {
        isMobile.value = width < 768
        isTablet.value = width >= 768 && width < 1024
    }
}

// 处理视图模式切换
const handleViewModeChange = (mode: 'desktop' | 'mobile') => {
    if (mode === 'mobile') {
        // 强制设置为移动端模式
        isMobile.value = true
        isTablet.value = false
        ElMessage.success('已切换到手机端视图模式')
    } else {
        // 恢复自动检测
        checkDevice()
        ElMessage.success('已切换到电脑端视图模式')
    }
}

onMounted(() => {
    checkDevice()
    window.addEventListener('resize', checkDevice)
})

onUnmounted(() => {
    window.removeEventListener('resize', checkDevice)
})

// 创建 axios 实例包装
const axiosInstance: any = {
    get: async (url: string, config?: any) => {
        return await createAxios({
            url,
            method: 'get',
            ...(config || {}),
        }, {
            showErrorMessage: true,
            showCodeMessage: true,
        })
    },
    post: async (url: string, data?: any, config?: any) => {
        return await createAxios({
            url,
            method: 'post',
            data,
            ...(config || {}),
        }, {
            showErrorMessage: true,
            showCodeMessage: true,
        })
    },
}

// 会员上下分相关
const userUpperDialog = ref(false)
const userLowerDialog = ref(false)
const userUpperLoading = ref(false)
const userLowerLoading = ref(false)
const userUpperForm = ref({
    user_id: null as number | null,
    money: 100,
})
const userLowerForm = ref({
    user_id: null as number | null,
    money: 100,
})

// 代理上下分相关
const agentUpperDialog = ref(false)
const agentLowerDialog = ref(false)
const agentUpperLoading = ref(false)
const agentLowerLoading = ref(false)
const agentUpperForm = ref({
    admin_id: null as number | null,
    money: 100,
})
const agentLowerForm = ref({
    admin_id: null as number | null,
    money: 100,
})

// 新增会员相关
const addUserDialog = ref(false)
const addUserLoading = ref(false)
const addUserFormRef = ref()
const addUserForm = ref({
    username: '',
    nickname: '',
    password: '',
    mobile: '',
    email: '',
    status: 'enable',
})

// 新增代理相关
const addAgentDialog = ref(false)
const addAgentLoading = ref(false)
const addAgentFormRef = ref()
const addAgentForm = ref({
    username: '',
    nickname: '',
    password: '',
    mobile: '',
    email: '',
    group_arr: [] as number[],
    status: 'enable',
})

// 删除菜单相关
const userDeleteMenuVisible = ref(false)
const agentDeleteMenuVisible = ref(false)
const currentDeleteUser = ref<any>(null)
const currentDeleteAgent = ref<any>(null)
const userDeleteMenuStyle = ref({ left: '0px', top: '0px' })
const agentDeleteMenuStyle = ref({ left: '0px', top: '0px' })

// 会员菜单相关（删除或复制链接）
const userMenuVisible = ref(false)
const currentUserMenu = ref<any>(null)
const userMenuStyle = ref({ left: '0px', top: '0px' })

// 列表相关
const userList = ref<any[]>([])
const agentList = ref<any[]>([])
const userListLoading = ref(false)
const agentListLoading = ref(false)
const userSearchKeyword = ref('')
const agentSearchKeyword = ref('')
const mainUserSearchKeyword = ref('')
const mainAgentSearchKeyword = ref('')

// 统计数据
const statsLoading = ref(false)
const userStats = ref({
    today_win_lose: '0.00',          // 今日输赢金额
    total_balance: '0.00',           // 总积分余额
    last_issue_win_lose: '0.00',     // 上局输赢结果
    current_issue_unsettled: '0.00', // 当局未结算金额
})
const agentStats = ref({
    today_upper: '0.00',     // 今日上分总额
    today_lower: '0.00',     // 今日下分总额
    today_diff: '0.00',      // 今日上下分落差
    total_balance: '0.00',   // 总余额
})

// 过滤后的列表
const filteredUserList = computed(() => {
    try {
        if (!userList.value || !Array.isArray(userList.value) || userList.value.length === 0) {
            return []
        }
        const searchKeyword = userSearchKeyword.value
        if (!searchKeyword || (typeof searchKeyword !== 'string' && typeof searchKeyword !== 'number')) {
            return userList.value
        }
        const keyword = String(searchKeyword).toLowerCase().trim()
        if (!keyword) {
            return userList.value
        }
        return userList.value.filter((user: any) => {
            if (!user || typeof user !== 'object') {
                return false
            }
            try {
                const username = (user.username && typeof user.username === 'string') ? user.username.toLowerCase() : ''
                const nickname = (user.nickname && typeof user.nickname === 'string') ? user.nickname.toLowerCase() : ''
                const id = (user.id !== undefined && user.id !== null) ? String(user.id).toLowerCase() : ''
                
                // 确保所有值都是字符串，然后才调用 includes
                if (typeof username === 'string' && username.includes(keyword)) {
                    return true
                }
                if (typeof nickname === 'string' && nickname.includes(keyword)) {
                    return true
                }
                if (typeof id === 'string' && id.includes(keyword)) {
                    return true
                }
                return false
            } catch (e) {
                console.error('过滤用户时出错:', e, user)
                return false
            }
        })
    } catch (e) {
        console.error('filteredUserList 计算错误:', e, userList.value, userSearchKeyword.value)
        return []
    }
})

const filteredAgentList = computed(() => {
    try {
        if (!agentList.value || !Array.isArray(agentList.value) || agentList.value.length === 0) {
            return []
        }
        const searchKeyword = agentSearchKeyword.value
        if (!searchKeyword || (typeof searchKeyword !== 'string' && typeof searchKeyword !== 'number')) {
            return agentList.value
        }
        const keyword = String(searchKeyword).toLowerCase().trim()
        if (!keyword) {
            return agentList.value
        }
        return agentList.value.filter((agent: any) => {
            if (!agent || typeof agent !== 'object') {
                return false
            }
            try {
                const username = (agent.username && typeof agent.username === 'string') ? agent.username.toLowerCase() : ''
                const nickname = (agent.nickname && typeof agent.nickname === 'string') ? agent.nickname.toLowerCase() : ''
                const id = (agent.id !== undefined && agent.id !== null) ? String(agent.id).toLowerCase() : ''
                
                // 确保所有值都是字符串，然后才调用 includes
                if (typeof username === 'string' && username.includes(keyword)) {
                    return true
                }
                if (typeof nickname === 'string' && nickname.includes(keyword)) {
                    return true
                }
                if (typeof id === 'string' && id.includes(keyword)) {
                    return true
                }
                return false
            } catch (e) {
                console.error('过滤代理时出错:', e, agent)
                return false
            }
        })
    } catch (e) {
        console.error('filteredAgentList 计算错误:', e, agentList.value, agentSearchKeyword.value)
        return []
    }
})

// 主页面显示的会员列表（带搜索过滤）
const filteredUserListMain = computed(() => {
    try {
        if (!userList.value || !Array.isArray(userList.value) || userList.value.length === 0) {
            return []
        }
        const searchKeyword = mainUserSearchKeyword.value
        if (!searchKeyword || (typeof searchKeyword !== 'string' && typeof searchKeyword !== 'number')) {
            return userList.value.slice(0, 20) // 主页面最多显示20条
        }
        const keyword = String(searchKeyword).toLowerCase().trim()
        if (!keyword) {
            return userList.value.slice(0, 20)
        }
        return userList.value.filter((user: any) => {
            if (!user || typeof user !== 'object') {
                return false
            }
            try {
                const username = (user.username && typeof user.username === 'string') ? user.username.toLowerCase() : ''
                const nickname = (user.nickname && typeof user.nickname === 'string') ? user.nickname.toLowerCase() : ''
                const id = (user.id !== undefined && user.id !== null) ? String(user.id).toLowerCase() : ''
                
                if (typeof username === 'string' && username.includes(keyword)) {
                    return true
                }
                if (typeof nickname === 'string' && nickname.includes(keyword)) {
                    return true
                }
                if (typeof id === 'string' && id.includes(keyword)) {
                    return true
                }
                return false
            } catch (e) {
                console.error('过滤用户时出错:', e, user)
                return false
            }
        }).slice(0, 20)
    } catch (e) {
        console.error('filteredUserListMain 计算错误:', e)
        return []
    }
})

// 主页面显示的代理列表（带搜索过滤）
const filteredAgentListMain = computed(() => {
    try {
        if (!agentList.value || !Array.isArray(agentList.value) || agentList.value.length === 0) {
            return []
        }
        const searchKeyword = mainAgentSearchKeyword.value
        if (!searchKeyword || (typeof searchKeyword !== 'string' && typeof searchKeyword !== 'number')) {
            return agentList.value.slice(0, 20) // 主页面最多显示20条
        }
        const keyword = String(searchKeyword).toLowerCase().trim()
        if (!keyword) {
            return agentList.value.slice(0, 20)
        }
        return agentList.value.filter((agent: any) => {
            if (!agent || typeof agent !== 'object') {
                return false
            }
            try {
                const username = (agent.username && typeof agent.username === 'string') ? agent.username.toLowerCase() : ''
                const nickname = (agent.nickname && typeof agent.nickname === 'string') ? agent.nickname.toLowerCase() : ''
                const id = (agent.id !== undefined && agent.id !== null) ? String(agent.id).toLowerCase() : ''
                
                if (typeof username === 'string' && username.includes(keyword)) {
                    return true
                }
                if (typeof nickname === 'string' && nickname.includes(keyword)) {
                    return true
                }
                if (typeof id === 'string' && id.includes(keyword)) {
                    return true
                }
                return false
            } catch (e) {
                console.error('过滤代理时出错:', e, agent)
                return false
            }
        }).slice(0, 20)
    } catch (e) {
        console.error('filteredAgentListMain 计算错误:', e)
        return []
    }
})

// 打开会员上分弹窗
const openUserUpperDialog = () => {
    userUpperForm.value = { user_id: null, money: 100 }
    userSearchKeyword.value = ''
    userUpperDialog.value = true
}

// 打开会员下分弹窗
const openUserLowerDialog = () => {
    userLowerForm.value = { user_id: null, money: 100 }
    userSearchKeyword.value = ''
    userLowerDialog.value = true
}

// 打开代理上分弹窗
const openAgentUpperDialog = () => {
    agentUpperForm.value = { admin_id: null, money: 100 }
    agentSearchKeyword.value = ''
    agentUpperDialog.value = true
}

// 打开代理下分弹窗
const openAgentLowerDialog = () => {
    agentLowerForm.value = { admin_id: null, money: 100 }
    agentSearchKeyword.value = ''
    agentLowerDialog.value = true
}

// 打开新增会员弹窗
const openAddUserDialog = () => {
    addUserForm.value = {
        username: '',
        nickname: '',
        password: '',
        mobile: '',
        email: '',
        status: 'enable',
    }
    addUserDialog.value = true
}

// 打开新增代理弹窗
const openAddAgentDialog = () => {
    addAgentForm.value = {
        username: '',
        nickname: '',
        password: '',
        mobile: '',
        email: '',
        group_arr: [],
        status: 'enable',
    }
    addAgentDialog.value = true
}

// 加载会员列表
const loadUserList = async () => {
    userListLoading.value = true
    try {
        const res = await axiosInstance.get('/admin/user.User/index', {
            params: {
                select: 1,
                limit: 100,
            },
        })
        console.log('会员列表响应:', res)
        if (res && res.code === 1) {
            const list = res.data?.list || []
            userList.value = list.map((item: any) => {
                if (!item || typeof item !== 'object') {
                    return null
                }
                return {
                    id: item.id || 0,
                    username: item.username || '',
                    nickname: item.nickname || '',
                    money: item.money || 0,
                }
            }).filter((item: any) => item !== null)
        } else {
            ElMessage.error(res?.msg || '加载会员列表失败')
            userList.value = []
        }
    } catch (e: any) {
        console.error('加载会员列表失败', e)
        const errorMsg = e?.response?.data?.msg || e?.msg || e?.message || '加载会员列表失败'
        ElMessage.error(errorMsg)
        userList.value = []
    } finally {
        userListLoading.value = false
    }
}

// 加载代理列表
const loadAgentList = async () => {
    agentListLoading.value = true
    try {
        const res = await axiosInstance.get('/admin/auth.Admin/index', {
            params: {
                select: 1,
                limit: 100,
                agent_only: 1,
            },
        })
        console.log('代理列表响应:', res)
        if (res && res.code === 1) {
            const levelNames: Record<number, string> = {
                1: '一级代理',
                2: '二级代理',
                3: '三级代理',
            }
            const list = res.data?.list || []
            agentList.value = list.map((item: any) => {
                if (!item || typeof item !== 'object') {
                    return null
                }
                return {
                    id: item.id || 0,
                    username: item.username || '',
                    nickname: item.nickname || '',
                    money: item.money || 0,
                    level: item.level || 0,
                    parent_id: item.parent_id || 0,
                    level_text: levelNames[item.level] || '未知',
                }
            }).filter((item: any) => item !== null)
        } else {
            ElMessage.error(res?.msg || '加载代理列表失败')
            agentList.value = []
        }
    } catch (e: any) {
        console.error('加载代理列表失败', e)
        const errorMsg = e?.response?.data?.msg || e?.msg || e?.message || '加载代理列表失败'
        ElMessage.error(errorMsg)
        agentList.value = []
    } finally {
        agentListLoading.value = false
    }
}

// 选择会员
const selectUser = (userId: number | undefined, type: 'upper' | 'lower') => {
    if (!userId) return
    if (type === 'upper') {
        userUpperForm.value.user_id = userId
    } else {
        userLowerForm.value.user_id = userId
    }
}

// 选择代理
const selectAgent = (adminId: number | undefined, type: 'upper' | 'lower') => {
    if (!adminId) return
    if (type === 'upper') {
        agentUpperForm.value.admin_id = adminId
    } else {
        agentLowerForm.value.admin_id = adminId
    }
}

// 执行会员上分
const doUserUpper = async () => {
    if (!userUpperForm.value.user_id || !userUpperForm.value.money || userUpperForm.value.money <= 0) {
        ElMessage.warning('请选择会员并输入正确的金额')
        return
    }
    
    userUpperLoading.value = true
    try {
        const res = await axiosInstance.post('/admin/Upperlower/directUpper', {
            user_id: userUpperForm.value.user_id,
            money: userUpperForm.value.money,
            target_type: 'user',
        })
        console.log('会员上分响应:', res)
        if (res && res.code === 1) {
            ElMessage.success(res.msg || '上分成功')
            userUpperDialog.value = false
            // 重新加载列表（包括主页面和弹窗）
            await loadUserList()
            await loadStats()
        } else {
            ElMessage.error(res?.msg || res?.data?.msg || '上分失败')
        }
    } catch (e: any) {
        console.error('会员上分失败:', e)
        let errorMsg = '请求失败'
        try {
            if (e?.response?.data?.msg && typeof e.response.data.msg === 'string') {
                errorMsg = e.response.data.msg
            } else if (e?.msg && typeof e.msg === 'string') {
                errorMsg = e.msg
            } else if (e?.message && typeof e.message === 'string') {
                errorMsg = e.message
            }
        } catch (err) {
            console.error('解析错误信息失败:', err)
        }
        ElMessage.error(errorMsg)
    } finally {
        userUpperLoading.value = false
    }
}

// 执行会员下分
const doUserLower = async () => {
    if (!userLowerForm.value.user_id || !userLowerForm.value.money || userLowerForm.value.money <= 0) {
        ElMessage.warning('请选择会员并输入正确的金额')
        return
    }
    
    userLowerLoading.value = true
    try {
        const res = await axiosInstance.post('/admin/Upperlower/directLower', {
            user_id: userLowerForm.value.user_id,
            money: userLowerForm.value.money,
            target_type: 'user',
        })
        if (res.code === 1) {
            ElMessage.success(res.msg || '下分成功')
            userLowerDialog.value = false
            // 重新加载列表
            await loadUserList()
            await loadStats()
        } else {
            ElMessage.error(res.msg || '下分失败')
        }
    } catch (e: any) {
        ElMessage.error(e.msg || e.message || '请求失败')
    } finally {
        userLowerLoading.value = false
    }
}

// 执行代理上分
const doAgentUpper = async () => {
    if (!agentUpperForm.value.admin_id || !agentUpperForm.value.money || agentUpperForm.value.money <= 0) {
        ElMessage.warning('请选择代理并输入正确的金额')
        return
    }
    
    agentUpperLoading.value = true
    try {
        const res = await axiosInstance.post('/admin/Upperlower/directUpper', {
            user_id: agentUpperForm.value.admin_id,
            money: agentUpperForm.value.money,
            target_type: 'agent',
        })
        console.log('代理上分响应:', res)
        if (res && res.code === 1) {
            ElMessage.success(res.msg || '上分成功')
            agentUpperDialog.value = false
            // 重新加载列表（包括主页面和弹窗）
            await loadAgentList()
            await loadStats()
        } else {
            ElMessage.error(res?.msg || res?.data?.msg || '上分失败')
        }
    } catch (e: any) {
        console.error('代理上分失败:', e)
        let errorMsg = '请求失败'
        try {
            if (e?.response?.data?.msg && typeof e.response.data.msg === 'string') {
                errorMsg = e.response.data.msg
            } else if (e?.msg && typeof e.msg === 'string') {
                errorMsg = e.msg
            } else if (e?.message && typeof e.message === 'string') {
                errorMsg = e.message
            }
        } catch (err) {
            console.error('解析错误信息失败:', err)
        }
        ElMessage.error(errorMsg)
    } finally {
        agentUpperLoading.value = false
    }
}

// 执行代理下分
const doAgentLower = async () => {
    if (!agentLowerForm.value.admin_id || !agentLowerForm.value.money || agentLowerForm.value.money <= 0) {
        ElMessage.warning('请选择代理并输入正确的金额')
        return
    }
    
    agentLowerLoading.value = true
    try {
        const res = await axiosInstance.post('/admin/Upperlower/directLower', {
            user_id: agentLowerForm.value.admin_id,
            money: agentLowerForm.value.money,
            target_type: 'agent',
        })
        if (res.code === 1) {
            ElMessage.success(res.msg || '下分成功')
            agentLowerDialog.value = false
            // 重新加载列表
            await loadAgentList()
            await loadStats()
        } else {
            ElMessage.error(res.msg || '下分失败')
        }
    } catch (e: any) {
        ElMessage.error(e.msg || e.message || '请求失败')
    } finally {
        agentLowerLoading.value = false
    }
}

// 加载统计数据
const loadStats = async () => {
    statsLoading.value = true
    try {
        const res = await axiosInstance.get('/admin/Upperlower/stats')
        console.log('统计数据响应:', res)
        if (res && res.code === 1) {
            if (res.data?.user_stats) {
                userStats.value = {
                    today_win_lose: res.data.user_stats.today_win_lose || '0.00',
                    total_balance: res.data.user_stats.total_balance || '0.00',
                    last_issue_win_lose: res.data.user_stats.last_issue_win_lose || '0.00',
                    current_issue_unsettled: res.data.user_stats.current_issue_unsettled || '0.00',
                }
            }
            if (res.data?.agent_stats) {
                agentStats.value = {
                    today_upper: res.data.agent_stats.today_upper || '0.00',
                    today_lower: res.data.agent_stats.today_lower || '0.00',
                    today_diff: res.data.agent_stats.today_diff || '0.00',
                    total_balance: res.data.agent_stats.total_balance || '0.00',
                }
            }
        } else {
            console.error('统计数据返回错误:', res)
        }
    } catch (e: any) {
        console.error('加载统计数据失败', e)
        ElMessage.error('加载统计数据失败：' + (e?.response?.data?.msg || e?.msg || e?.message || '未知错误'))
    } finally {
        statsLoading.value = false
    }
}

// 新增会员
const doAddUser = async () => {
    if (!addUserForm.value.username || !addUserForm.value.password) {
        ElMessage.warning('请输入用户名和密码')
        return
    }
    
    addUserLoading.value = true
    try {
        const res = await axiosInstance.post('/admin/user.User/add', addUserForm.value)
        if (res && res.code === 1) {
            ElMessage.success(res.msg || '新增会员成功')
            addUserDialog.value = false
            await loadUserList()
            await loadStats()
        } else {
            ElMessage.error(res?.msg || '新增会员失败')
        }
    } catch (e: any) {
        console.error('新增会员失败:', e)
        const errorMsg = e?.response?.data?.msg || e?.msg || e?.message || '新增会员失败'
        ElMessage.error(errorMsg)
    } finally {
        addUserLoading.value = false
    }
}

// 新增代理
const doAddAgent = async () => {
    if (!addAgentForm.value.username || !addAgentForm.value.password) {
        ElMessage.warning('请输入用户名和密码')
        return
    }
    
    if (!addAgentForm.value.group_arr || addAgentForm.value.group_arr.length === 0) {
        ElMessage.warning('请选择代理级别')
        return
    }
    
    addAgentLoading.value = true
    try {
        const res = await axiosInstance.post('/admin/upperlower/addagent', addAgentForm.value)
        if (res && res.code === 1) {
            ElMessage.success(res.msg || '新增代理成功')
            addAgentDialog.value = false
            await loadAgentList()
            await loadStats()
        } else {
            ElMessage.error(res?.msg || '新增代理失败')
        }
    } catch (e: any) {
        console.error('新增代理失败:', e)
        const errorMsg = e?.response?.data?.msg || e?.msg || e?.message || '新增代理失败'
        ElMessage.error(errorMsg)
    } finally {
        addAgentLoading.value = false
    }
}

// 显示会员菜单（根据权限显示删除或复制链接）
const showUserMenu = (event: MouseEvent, user: any) => {
    event.stopPropagation()
    currentUserMenu.value = user
    const rect = (event.target as HTMLElement).getBoundingClientRect()
    userMenuStyle.value = {
        left: rect.left + 'px',
        top: (rect.bottom + 5) + 'px',
    }
    userMenuVisible.value = true
    
    // 点击其他地方关闭菜单
    const closeMenu = (e: MouseEvent) => {
        if (!(e.target as HTMLElement).closest('.delete-menu') && 
            !(e.target as HTMLElement).closest('.balance-name')) {
            userMenuVisible.value = false
            document.removeEventListener('click', closeMenu)
        }
    }
    setTimeout(() => {
        document.addEventListener('click', closeMenu)
    }, 100)
}

// 显示会员删除菜单（保留用于兼容）
const showUserDeleteMenu = (event: MouseEvent, user: any) => {
    showUserMenu(event, user)
}

// 显示代理删除菜单
const showAgentDeleteMenu = (event: MouseEvent, agent: any) => {
    event.stopPropagation()
    currentDeleteAgent.value = agent
    const rect = (event.target as HTMLElement).getBoundingClientRect()
    agentDeleteMenuStyle.value = {
        left: rect.left + 'px',
        top: (rect.bottom + 5) + 'px',
    }
    agentDeleteMenuVisible.value = true
    
    // 点击其他地方关闭菜单
    const closeMenu = (e: MouseEvent) => {
        if (!(e.target as HTMLElement).closest('.delete-menu') && 
            !(e.target as HTMLElement).closest('.balance-name')) {
            agentDeleteMenuVisible.value = false
            document.removeEventListener('click', closeMenu)
        }
    }
    setTimeout(() => {
        document.addEventListener('click', closeMenu)
    }, 100)
}

// 处理会员删除
const handleUserDeleteCommand = async (user: any) => {
    userMenuVisible.value = false
    if (!user || !user.id) return
    
    try {
        await ElMessageBox.confirm(
            `确定要删除会员 "${user.nickname || user.username}" 吗？此操作不可恢复！`,
            '删除确认',
            {
                confirmButtonText: '确定删除',
                cancelButtonText: '取消',
                type: 'warning',
            }
        )
        
        const res = await axiosInstance.post('/admin/user.User/del', {
            ids: [user.id]
        })
        
        if (res && res.code === 1) {
            ElMessage.success(res.msg || '删除成功')
            await loadUserList()
            await loadStats()
        } else {
            ElMessage.error(res?.msg || '删除失败')
        }
    } catch (e: any) {
        if (e !== 'cancel') {
            console.error('删除会员失败:', e)
            const errorMsg = e?.response?.data?.msg || e?.msg || e?.message || '删除失败'
            ElMessage.error(errorMsg)
        }
    }
}

// 复制会员链接
const handleCopyUserLink = async (user: any) => {
    userMenuVisible.value = false
    if (!user || !user.id) return
    
    try {
        const res = await axiosInstance.get('/admin/user.User/getUserLink', {
            params: {
                user_id: user.id
            }
        })
        
        if (res && res.code === 1 && res.data?.link) {
            // 复制到剪贴板
            await navigator.clipboard.writeText(res.data.link)
            ElMessage.success('链接已复制到剪贴板')
        } else {
            ElMessage.error(res?.msg || '获取链接失败')
        }
    } catch (e: any) {
        console.error('复制链接失败:', e)
        // 如果 clipboard API 不可用，使用传统方法
        try {
            const res = await axiosInstance.get('/admin/user.User/getUserLink', {
                params: {
                    user_id: user.id
                }
            })
            
            if (res && res.code === 1 && res.data?.link) {
                const textarea = document.createElement('textarea')
                textarea.value = res.data.link
                textarea.style.position = 'fixed'
                textarea.style.opacity = '0'
                document.body.appendChild(textarea)
                textarea.select()
                document.execCommand('copy')
                document.body.removeChild(textarea)
                ElMessage.success('链接已复制到剪贴板')
            } else {
                ElMessage.error(res?.msg || '获取链接失败')
            }
        } catch (err: any) {
            const errorMsg = err?.response?.data?.msg || err?.msg || err?.message || '复制链接失败'
            ElMessage.error(errorMsg)
        }
    }
}

// 处理代理删除
const handleAgentDeleteCommand = async (agent: any) => {
    agentDeleteMenuVisible.value = false
    if (!agent || !agent.id) return
    
    try {
        await ElMessageBox.confirm(
            `确定要删除代理 "${agent.nickname || agent.username}" 吗？此操作不可恢复！`,
            '删除确认',
            {
                confirmButtonText: '确定删除',
            cancelButtonText: '取消',
                type: 'warning',
            }
        )
        
        const res = await axiosInstance.post('/admin/auth.Admin/del', {
            ids: [agent.id]
        })
        
        if (res && res.code === 1) {
            ElMessage.success(res.msg || '删除成功')
            await loadAgentList()
            await loadStats()
        } else {
            ElMessage.error(res?.msg || '删除失败')
        }
    } catch (e: any) {
        if (e !== 'cancel') {
            console.error('删除代理失败:', e)
            const errorMsg = e?.response?.data?.msg || e?.msg || e?.message || '删除失败'
            ElMessage.error(errorMsg)
        }
    }
}

// 右键菜单（备用）
const showUserContextMenu = (event: MouseEvent, user: any) => {
    showUserMenu(event, user)
}

const showAgentContextMenu = (event: MouseEvent, agent: any) => {
    showAgentDeleteMenu(event, agent)
}

// 页面加载时自动加载列表
onMounted(() => {
    loadUserList()
    loadAgentList()
    loadStats()
})
</script>

<style scoped lang="scss">
// 视图切换器
.view-switcher {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding: 15px 20px;
    background: linear-gradient(135deg, var(--ba-bg-color-overlay) 0%, var(--el-color-primary-light-9) 100%);
    border-radius: var(--el-border-radius-base);
    box-shadow: var(--el-box-shadow-light);
    border: 1px solid var(--el-border-color-lighter);
    transition: all 0.3s;
    
    @media screen and (max-width: 768px) {
        flex-direction: column;
        gap: 12px;
        padding: 12px 15px;
        margin-bottom: 15px;
    }
    
    :deep(.el-radio-group) {
        .el-radio-button {
            .el-radio-button__inner {
                display: flex;
                align-items: center;
                gap: 6px;
                padding: 10px 20px;
                font-weight: 500;
                transition: all 0.3s;
                
                @media screen and (max-width: 768px) {
                    padding: 8px 15px;
                    font-size: 13px;
                }
                
                .switcher-text {
                    margin-left: 4px;
                }

        &:hover {
            transform: translateY(-2px);
                    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
                }
            }
            
            &.is-active {
                .el-radio-button__inner {
                    background: var(--el-color-primary);
                    border-color: var(--el-color-primary);
                    color: var(--el-color-white);
                    box-shadow: 0 2px 8px rgba(64, 158, 255, 0.3);
                }
            }
        }
    }
    
    .view-indicator {
        display: flex;
        align-items: center;
        gap: 8px;
        
        .el-tag {
            font-weight: 500;
            padding: 6px 12px;
        }
        
        &.mobile {
            .el-tag {
                animation: pulse 2s infinite;
            }
        }
    }
}

// 移动端视图模式
.mobile-view {
    .el-col {
        @media screen and (min-width: 769px) {
            // 强制单列布局
            flex: 0 0 100%;
            max-width: 100%;
        }
    }
    
    // 在移动端视图模式下，强制应用移动端样式
    .operation-card {
        margin-bottom: 15px;
        
        .operation-buttons {
            gap: 10px;
            padding: 15px 10px;
            
            .operation-btn {
                height: 48px;
                font-size: 14px;
            }
        }
        
        .balance-list {
            .list-content {
                max-height: 300px;
            }
        }
    }
}

@keyframes pulse {
    0%, 100% {
        opacity: 1;
        transform: scale(1);
    }
    50% {
        opacity: 0.8;
        transform: scale(1.05);
    }
}

.operation-card {
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
        flex-wrap: wrap;
        gap: 10px;

            .card-title {
            font-size: 18px;
            font-weight: bold;
            color: #303133;
            
            @media screen and (max-width: 768px) {
                font-size: 16px;
            }
        }
    }
    
    .operation-buttons {
                display: flex;
        gap: 20px;
        justify-content: center;
        padding: 20px;
        flex-wrap: wrap;
        
        @media screen and (max-width: 768px) {
                gap: 10px;
            padding: 15px 10px;
        }
        
        .operation-btn {
            flex: 1;
            min-width: 120px;
            height: 60px;
                font-size: 16px;
            
            @media screen and (max-width: 768px) {
                height: 48px;
                font-size: 14px;
                min-width: 100px;
            }
            
            .el-icon {
                margin-right: 8px;
                font-size: 20px;
                
                @media screen and (max-width: 768px) {
                    font-size: 16px;
                    margin-right: 4px;
                }
            }
        }
    }
    
    .stats-info {
        display: flex;
        flex-direction: column;
        gap: 10px;
        padding: 12px 15px;
        margin-bottom: 15px;
        background: linear-gradient(135deg, #f5f7fa 0%, #e9ecef 100%);
        border-radius: 6px;
        border: 1px solid #e4e7ed;
        
        @media screen and (max-width: 768px) {
            padding: 10px 12px;
            gap: 8px;
            margin-bottom: 12px;
        }
        
        .stat-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
            
            @media screen and (max-width: 768px) {
                font-size: 13px;
                flex-wrap: wrap;
                gap: 4px;
            }
            
            .stat-label {
                color: #606266;
                font-weight: 500;
                
                @media screen and (max-width: 768px) {
                font-size: 12px;
                }
            }
            
            .stat-value {
                color: #303133;
                font-weight: 600;
                font-size: 15px;
                
                @media screen and (max-width: 768px) {
                    font-size: 14px;
                }
                
                &.positive {
                    color: #67c23a;
                }
                
                &.negative {
                    color: #f56c6c;
                }
            }
        }
    }
    
    .balance-list {
        margin-top: 20px;
        border-top: 1px solid #dcdfe6;
        padding-top: 15px;
        
        @media screen and (max-width: 768px) {
            margin-top: 15px;
            padding-top: 10px;
        }
        
        .list-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
            font-weight: bold;
            color: #303133;
            flex-wrap: wrap;
            gap: 8px;
            
            @media screen and (max-width: 768px) {
                font-size: 14px;
                margin-bottom: 8px;
            }
        }
        
        .list-content {
            max-height: 400px;
            overflow-y: auto;

            @media screen and (max-width: 768px) {
                max-height: 300px;
            }
            
            .balance-item {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 12px;
                margin-bottom: 8px;
                background-color: #f5f7fa;
                border-radius: 4px;
                transition: all 0.3s;
                
                @media screen and (max-width: 768px) {
                    padding: 10px 8px;
                    margin-bottom: 6px;
                    flex-wrap: wrap;
                }

                &:hover {
                    background-color: #ecf5ff;
                }
                
                &:active {
                    background-color: #d9ecff;
                }
                
                .balance-info {
                    flex: 1;
                    min-width: 0;
                    
                    .balance-name {
                        font-size: 14px;
                        color: #303133;
                        font-weight: 500;
                        margin-bottom: 4px;
                        word-break: break-word;
                        cursor: pointer;
                        user-select: none;
                        transition: color 0.3s;
                        
                        &:hover {
                            color: #409eff;
                        }
                        
                        @media screen and (max-width: 768px) {
                            font-size: 13px;
                            margin-bottom: 2px;
                        }
                    }
                    
                    .balance-meta {
                        font-size: 12px;
                        color: #909399;
                        word-break: break-word;
                        
                        @media screen and (max-width: 768px) {
                            font-size: 11px;
                        }
                    }
                }
                
                .balance-amount {
                        font-size: 16px;
                        font-weight: bold;
                    color: #409eff;
                    white-space: nowrap;
                    margin-left: 10px;
                    
                    @media screen and (max-width: 768px) {
                        font-size: 14px;
                        margin-left: 8px;
                        width: 100%;
                        text-align: right;
                        margin-top: 4px;
                    }
                }
            }
            
            .empty-tip {
                text-align: center;
                padding: 40px;
                color: #909399;
                font-size: 14px;
                
                @media screen and (max-width: 768px) {
                    padding: 30px 20px;
                    font-size: 13px;
                }
            }
        }
    }
}

// 弹窗响应式优化
:deep(.el-dialog) {
    @media screen and (max-width: 768px) {
        margin: 0 !important;
        border-radius: 0;
        
        .el-dialog__header {
            padding: 15px;
        }
        
        .el-dialog__body {
            padding: 15px;
        }
        
        .el-dialog__footer {
            padding: 15px;
        }
    }
}

// 对话框内容响应式
.dialog-content {
    @media screen and (max-width: 768px) {
        .user-list {
            max-height: 50vh !important;
        }
        
        .el-form-item {
            margin-bottom: 15px;
        }
        
        .el-input-number {
            width: 100% !important;
        }
    }
}

.dialog-content {
    .user-list {
        max-height: 400px;
        overflow-y: auto;
        border: 1px solid #dcdfe6;
                    border-radius: 4px;
                    padding: 8px;
        
        @media screen and (max-width: 768px) {
            max-height: 50vh;
            padding: 6px;
        }
        
        .list-item {
                        display: flex;
                        align-items: center;
            justify-content: space-between;
            padding: 12px;
            margin-bottom: 8px;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s;
            border: 1px solid transparent;
            -webkit-tap-highlight-color: transparent;
            
            @media screen and (max-width: 768px) {
                padding: 10px 8px;
                margin-bottom: 6px;
                min-height: 60px;
            }

            &:hover {
                background-color: #f5f7fa;
            }
            
            &:active {
                background-color: #e4e7ed;
            }
            
            &.active {
                background-color: #ecf5ff;
                border-color: #409eff;
                
                .item-name {
                    color: #409eff;
                    font-weight: bold;
                }
            }

            .item-info {
                flex: 1;
                min-width: 0;
                
                .item-name {
                    font-size: 14px;
                    color: #303133;
                    margin-bottom: 4px;
                    word-break: break-word;
                    
                    @media screen and (max-width: 768px) {
                        font-size: 13px;
                        margin-bottom: 2px;
                    }
                }
                
                .item-meta {
                    font-size: 12px;
                    color: #909399;
                    word-break: break-word;
                    
                    @media screen and (max-width: 768px) {
                        font-size: 11px;
                    }
                }
            }
            
            .check-icon {
                color: #409eff;
                font-size: 18px;
                flex-shrink: 0;
                margin-left: 8px;
                
                @media screen and (max-width: 768px) {
                    font-size: 16px;
                    margin-left: 6px;
                }
            }
        }
        
        .empty-tip {
            text-align: center;
            padding: 40px;
            color: #909399;
            font-size: 14px;
            
            @media screen and (max-width: 768px) {
                padding: 30px 20px;
                font-size: 13px;
            }
        }
    }
    
    // 搜索框响应式
    .el-input {
        @media screen and (max-width: 768px) {
            margin-bottom: 12px;
        }
    }
    
    // 表单项响应式
    .el-form-item {
        @media screen and (max-width: 768px) {
            margin-bottom: 15px;
            
            .el-form-item__label {
                font-size: 13px;
            }
        }
    }
    
    // 数字输入框响应式
    .el-input-number {
        @media screen and (max-width: 768px) {
            width: 100% !important;
        }
    }
}

// 删除菜单样式
.delete-menu {
    position: fixed;
    background: white;
    border: 1px solid #dcdfe6;
    border-radius: 4px;
    box-shadow: 0 2px 12px 0 rgba(0, 0, 0, 0.1);
    z-index: 2000;
    min-width: 120px;
    padding: 4px 0;
    
    .delete-menu-item {
        padding: 8px 16px;
        cursor: pointer;
        color: #f56c6c;
                font-size: 14px;
        display: flex;
        align-items: center;
        gap: 6px;
        transition: background-color 0.3s;
        
        &:hover {
            background-color: #fef0f0;
        }
        
        .el-icon {
            font-size: 16px;
        }
        
        // 复制链接样式
        &[style*="color: #409eff"],
        &:not([style*="color: #f56c6c"]) {
            color: #409eff;
            
            &:hover {
                background-color: #ecf5ff;
            }
        }
    }
}
</style>
