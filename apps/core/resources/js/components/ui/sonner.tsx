import { Toaster as KampiloToaster, type ToasterProps } from '@kampilo/ui/components/sonner';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { useAppearance } from '@/hooks/use-appearance';
export function Toaster(props: ToasterProps) {
  const { appearance } = useAppearance();
  useFlashToast();
  return <KampiloToaster theme={appearance} {...props} />;
}
