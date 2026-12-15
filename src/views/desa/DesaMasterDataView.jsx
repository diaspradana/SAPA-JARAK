import React, { Suspense, lazy, useState } from 'react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '../../components/ui/tabs';

const ForwardTargetsTab = lazy(() => import('./master/ForwardTargetsTab'));
const SurveyCriteriaTab = lazy(() => import('./master/SurveyCriteriaTab'));
const DocumentRequirementsTab = lazy(() => import('./master/DocumentRequirementsTab'));

export default function DesaMasterDataView({ onNotify }) {
  const [activeTab, setActiveTab] = useState('targets');

  return (
    <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-6">
      <Tabs value={activeTab} onValueChange={setActiveTab}>
        <TabsList className="grid w-full grid-cols-3 sm:w-auto sm:inline-flex">
          <TabsTrigger value="targets">Dinas Tujuan</TabsTrigger>
          <TabsTrigger value="criteria">Checklist Survei</TabsTrigger>
          <TabsTrigger value="documents">Syarat Dokumen</TabsTrigger>
        </TabsList>

        <Suspense fallback={<p className="py-6 text-sm text-muted-foreground" role="status">Memuat tab data master...</p>}>
          <TabsContent value="targets" className="pt-4">
            {activeTab === 'targets' && <ForwardTargetsTab onNotify={onNotify} />}
          </TabsContent>
          <TabsContent value="criteria" className="pt-4">
            {activeTab === 'criteria' && <SurveyCriteriaTab onNotify={onNotify} />}
          </TabsContent>
          <TabsContent value="documents" className="pt-4">
            {activeTab === 'documents' && <DocumentRequirementsTab onNotify={onNotify} />}
          </TabsContent>
        </Suspense>
      </Tabs>
    </section>
  );
}
