<?php

return array (
  'contract_status' => 
  array (
    'draft' => '草稿',
    'pending' => '待定',
    'active' => '活跃',
    'completed' => '已完成',
    'cancelled' => '已取消',
    'expired' => '已过期',
    'open' => '开放',
  ),
  'contract_type' => 
  array (
    'sale' => '出售',
    'rent' => '租赁',
    'rent_monthly' => '月租',
    'rent_yearly' => '年租',
    'rent_daily' => '日租',
    'execution' => '执行 / 承包合同',
  ),
  'invoice_status' => 
  array (
    'draft' => '草稿',
    'sent' => '已发送',
    'paid' => '已付款',
    'partially_paid' => '部分付款',
    'overdue' => '逾期',
    'cancelled' => '已取消',
  ),
  'invoice_type' => 
  array (
    'sale' => '销售',
    'purchase' => '采购',
    'rent' => '租金',
    'deposit' => '押金',
    'commission' => '佣金',
    'progress_claim' => '进度款',
    'down_payment' => '首付',
    'retention' => '保留金',
    'variation' => '变更工程',
  ),
  'payment_method' => 
  array (
    'cash' => '现金',
    'bank_transfer' => '银行转账',
    'cheque' => '支票',
    'card' => '卡',
    'online' => '在线',
  ),
  'task_type' => 
  array (
    'task' => '任务',
    'maintenance' => '维护',
    'follow_up' => '跟进',
    'inspection' => '检查',
  ),
  'task_status' => 
  array (
    'open' => '开放',
    'assigned' => '已分配',
    'in_progress' => '进行中',
    'done' => '已完成',
    'cancelled' => '已取消',
  ),
  'task_priority' => 
  array (
    'low' => '低',
    'medium' => '中',
    'normal' => '普通',
    'high' => '高',
    'urgent' => '紧急',
  ),
  'visit_status' => 
  array (
    'planned' => '已计划',
    'checked_in' => '现场',
    'completed' => '已完成',
    'cancelled' => '已取消',
  ),
  'smart_broker_mode' => 
  array (
    'basic' => '关键词匹配',
    'ai' => 'AI匹配',
  ),
  'execution_request_priority' => 
  array (
    'low' => '低',
    'medium' => '中',
    'high' => '高',
    'urgent' => '紧急',
  ),
  'execution_request_status' => 
  array (
    'open' => '开放',
    'awarded' => '已授标',
    'completed' => '已完成',
    'closed' => '已关闭',
    'cancelled' => '已取消',
  ),
  'execution_bid_status' => 
  array (
    'pending' => '待处理',
    'accepted' => '已接受',
    'rejected' => '已拒绝',
  ),
  'bids_count' => ':count 个投标',
);
