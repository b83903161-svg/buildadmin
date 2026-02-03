<template>
    <!-- 移动端菜单按钮 -->
    <el-button
        v-if="isMobile"
        class="mobile-menu-trigger"
        :icon="menuDrawerVisible ? 'Close' : 'Menu'"
        @click="toggleMenuDrawer"
        circle
        size="large"
    />
    
    <!-- 移动端菜单抽屉 -->
    <el-drawer
        v-model="menuDrawerVisible"
        :with-header="false"
        direction="ltr"
        size="280px"
        class="mobile-menu-drawer"
    >
        <div class="mobile-menu-content">
            <!-- Logo区域 -->
            <div class="mobile-menu-logo" v-if="config.layout.menuShowTopBar">
                <Logo />
            </div>
            
            <!-- 菜单内容 -->
            <el-scrollbar class="mobile-menu-scrollbar">
                <el-menu
                    class="mobile-menu-vertical"
                    :default-active="state.defaultActive"
                    :unique-opened="config.layout.menuUniqueOpened"
                    @select="handleMenuSelect"
                    :collapse="false"
                >
                    <MenuTree :menus="navTabs.state.tabsViewRoutes" :extends="{ position: 'mobile', level: 1 }" />
                </el-menu>
            </el-scrollbar>
        </div>
    </el-drawer>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted, onUnmounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useConfig } from '/@/stores/config'
import { useNavTabs } from '/@/stores/navTabs'
import Logo from '/@/layouts/backend/components/logo.vue'
import MenuTree from '/@/layouts/backend/components/menus/menuTree.vue'
import { getMenuKey } from '/@/utils/router'

defineOptions({
    name: 'mobile-menu',
})

const config = useConfig()
const navTabs = useNavTabs()
const route = useRoute()

const menuDrawerVisible = ref(false)
const isMobile = ref(false)

const state = reactive({
    defaultActive: '',
})

const checkDevice = () => {
    isMobile.value = window.innerWidth < 1024
    if (!isMobile.value) {
        menuDrawerVisible.value = false
    }
}

const toggleMenuDrawer = () => {
    menuDrawerVisible.value = !menuDrawerVisible.value
}

const handleMenuSelect = (index: string) => {
    // 菜单选择后关闭抽屉
    setTimeout(() => {
        menuDrawerVisible.value = false
    }, 300)
}

const currentRouteActive = () => {
    const tabView = navTabs.getTabsViewDataByRoute(route)
    if (tabView) {
        state.defaultActive = getMenuKey(tabView, tabView.meta!.matched as string)
    }
}

onMounted(() => {
    checkDevice()
    currentRouteActive()
    window.addEventListener('resize', checkDevice)
    
    // 监听路由变化
    watch(() => route.path, () => {
        currentRouteActive()
        if (isMobile.value) {
            menuDrawerVisible.value = false
        }
    })
})

onUnmounted(() => {
    window.removeEventListener('resize', checkDevice)
})
</script>

<style scoped lang="scss">
.mobile-menu-trigger {
    position: fixed;
    top: 15px;
    left: 15px;
    z-index: 2000;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
    
    @media screen and (min-width: 1024px) {
        display: none;
    }
}

.mobile-menu-drawer {
    :deep(.el-drawer__body) {
        padding: 0;
    }
}

.mobile-menu-content {
    display: flex;
    flex-direction: column;
    height: 100%;
    
    .mobile-menu-logo {
        padding: 15px;
        border-bottom: 1px solid var(--el-border-color-light);
    }
    
    .mobile-menu-scrollbar {
        flex: 1;
        height: calc(100vh - 80px);
    }
}

.mobile-menu-vertical {
    border: 0;
    padding: 10px 0;
    --el-menu-bg-color: v-bind('config.getColorVal("menuBackground")');
    --el-menu-text-color: v-bind('config.getColorVal("menuColor")');
    --el-menu-active-color: v-bind('config.getColorVal("menuActiveColor")');
    
    :deep(.el-menu-item),
    :deep(.el-sub-menu__title) {
        height: 50px;
        line-height: 50px;
        font-size: 15px;
        padding: 0 20px !important;
        cursor: pointer;
        user-select: none;
        -webkit-tap-highlight-color: transparent;
    }
    
    :deep(.el-sub-menu .el-menu-item) {
        height: 45px;
        line-height: 45px;
        padding-left: 40px !important;
    }
    
    :deep(.el-menu-item:hover),
    :deep(.el-sub-menu__title:hover) {
        background-color: v-bind('config.getColorVal("menuActiveBackground")');
    }
    
    :deep(.el-menu-item.is-active) {
        background-color: v-bind('config.getColorVal("menuActiveBackground")');
        color: v-bind('config.getColorVal("menuActiveColor")');
    }
}

@media screen and (min-width: 1024px) {
    .mobile-menu-drawer {
        display: none;
    }
}
</style>
