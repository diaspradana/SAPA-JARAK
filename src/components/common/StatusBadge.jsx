import React from 'react';
import {
  CheckCircle2,
  Clock,
  FileCheck2,
  FileSearch,
  RotateCcw,
  Send,
  XCircle
} from 'lucide-react';
import { Badge } from '../ui/badge';
import { cn } from '../../lib/utils';
import { APPLICATION_STATUSES } from '../../data/applicationConstants';

const STATUS_ICONS = {
  SUBMITTED: Clock,
  SURVEYED: FileSearch,
  NEEDS_COMPLETION: RotateCcw,
  VERIFIED: FileCheck2,
  FORWARDED: Send,
  REJECTED: XCircle
};

const STATUS_VARIANTS = {
  neutral: 'neutral',
  info: 'info',
  warning: 'warning',
  success: 'success',
  destructive: 'destructive'
};

export default function StatusBadge({ status, label, size = 'md', showIcon = true, className }) {
  const config = APPLICATION_STATUSES[status] || APPLICATION_STATUSES.SUBMITTED;
  const IconComponent = STATUS_ICONS[status] || CheckCircle2;
  const sizeClasses = {
    sm: 'text-[10px] px-1.5 py-0.5 gap-1 font-semibold',
    md: 'text-xs px-2.5 py-0.5 gap-1.5 font-bold',
    lg: 'text-xs px-3 py-1 gap-1.5 font-bold'
  }[size] || 'text-xs px-2.5 py-0.5 gap-1.5 font-bold';

  return (
    <Badge
      variant={STATUS_VARIANTS[config.color]}
      className={cn(sizeClasses, 'shadow-2xs', className)}
    >
      {showIcon && <IconComponent size={size === 'sm' ? 11 : 13} className="shrink-0" />}
      <span>{label || config.label}</span>
    </Badge>
  );
}
