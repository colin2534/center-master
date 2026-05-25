#!/bin/bash

# 环境引入
source /home/builder/.bashrc
# 安装npm
nvm install 24
nvm use 24
# 安装包
npm i -g yarn
yarn
# 构建
yarn build
