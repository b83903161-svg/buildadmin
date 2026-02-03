<template>
    <div class="nav-bar">
        <NavTabs ref="layoutNavTabsRef" />
        <NavMenus />
    </div>
</template>

<script setup lang="ts">
import { useConfig } from '/@/stores/config'
import NavTabs from '/@/layouts/backend/components/navBar/tabs.vue'
import NavMenus from '../navMenus.vue'
import { layoutNavTabsRef } from '/@/stores/refs'

const config = useConfig()
</script>

<style lang="scss" scoped>
.nav-bar {
    display: flex;
    height: 50px;
    margin: 20px var(--ba-main-space) 0 var(--ba-main-space);
    
    @media screen and (max-width: 1024px) {
        margin: 60px 10px 0 10px;
        height: auto;
        min-height: 50px;
    }
    
    :deep(.nav-tabs) {
        display: flex;
        height: 100%;
        position: relative;
        overflow-x: auto;
        overflow-y: hidden;
        -webkit-overflow-scrolling: touch;
        
        @media screen and (max-width: 1024px) {
            height: auto;
            min-height: 45px;
        }
        
        .ba-nav-tab {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 20px;
            cursor: pointer;
            z-index: 1;
            user-select: none;
            opacity: 0.7;
            color: v-bind('config.getColorVal("headerBarTabColor")');
            white-space: nowrap;
            min-width: 80px;
            
            @media screen and (max-width: 1024px) {
                padding: 0 15px;
                font-size: 13px;
                min-width: 70px;
            }
            
            .close-icon {
                padding: 2px;
                margin: 2px 0 0 4px;
                
                @media screen and (max-width: 1024px) {
                    margin: 2px 0 0 2px;
                }
            }
            .close-icon:hover {
                background: var(--ba-color-primary-light);
                color: var(--el-border-color) !important;
                border-radius: 50%;
            }
            &.active {
                color: v-bind('config.getColorVal("headerBarTabActiveColor")');
            }
            &:hover {
                opacity: 1;
            }
            
            &:active {
                opacity: 0.8;
            }
        }
        .nav-tabs-active-box {
            position: absolute;
            height: 40px;
            border-radius: var(--el-border-radius-base);
            background-color: v-bind('config.getColorVal("headerBarTabActiveBackground")');
            box-shadow: var(--el-box-shadow-light);
            transition: all 0.2s;
            -webkit-transition: all 0.2s;
            
            @media screen and (max-width: 1024px) {
                height: 35px;
            }
        }
    }
}
</style>
