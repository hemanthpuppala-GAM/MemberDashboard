import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import toast from "react-hot-toast";
import { Download, HeartHandshake, Trash2 } from "lucide-react";
import Card from "../../ui/Card";
import DataTable from "../../ui/DataTable";
import Modal from "../../ui/Modal";
import Button from "../../ui/Button";
import ConfirmModal from "../../ui/ConfirmModal";
import Field, { Select } from "../../ui/Field";
import { StatusBadge } from "../../ui/Badge";
import { api, downloadAuthed } from "../../../lib/api";
import { usePermissions } from "../../usePermissions";

const STATUSES = ["new", "reviewing", "contacted", "approved", "archived"];

export default function VolunteerApplicationsPage() {
  const { can } = usePermissions();
  const canEdit = can("volunteers.edit");
  const canDelete = can("volunteers.delete");

  const [applications, setApplications] = useState([]);
  const [lastPage, setLastPage] = useState(1);
  const [categories, setCategories] = useState([]);
  const [loading, setLoading] = useState(true);

  const [categoryFilter, setCategoryFilter] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [search, setSearch] = useState("");
  const [pagination, setPagination] = useState({ pageIndex: 0, pageSize: 20 });
  const [active, setActive] = useState(null);
  const [toDelete, setToDelete] = useState(null);

  const loadApplications = () =>
    api
      .volunteerApplications({
        page: pagination.pageIndex + 1,
        per_page: pagination.pageSize,
        ...(search ? { search } : {}),
        ...(categoryFilter ? { category_id: categoryFilter } : {}),
        ...(statusFilter ? { status: statusFilter } : {}),
      })
      .then((res) => {
        setApplications(res.data);
        setLastPage(res.last_page ?? 1);
      });

  const handleSearchChange = (value) => {
    setSearch(value);
    setPagination((p) => ({ ...p, pageIndex: 0 }));
  };

  const handleFilterChange = (setter) => (value) => {
    setter(value);
    setPagination((p) => ({ ...p, pageIndex: 0 }));
  };

  useEffect(() => {
    api.volunteerCategories().then(setCategories).catch((err) => toast.error(err.message ?? "Failed to load categories"));
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- resets the spinner when page/search/filters change
    setLoading(true);
    loadApplications()
      .catch((err) => toast.error(err.message ?? "Failed to load volunteer applications"))
      .finally(() => setLoading(false));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pagination.pageIndex, pagination.pageSize, search, categoryFilter, statusFilter]);

  const categoryName = (id) => categories.find((c) => c.id === id)?.name;
  const teamNames = (a) => {
    const names = (a.teams ?? []).map((slug) => categories.find((c) => c.slug === slug)?.name ?? slug);
    return names.length ? names.join(", ") : a.category?.name ?? categoryName(a.category_id) ?? "—";
  };

  const columns = useMemo(
    () => [
      { accessorKey: "member_code", header: "Member ID", cell: ({ getValue }) => <span className="font-mono text-[12.5px] whitespace-nowrap">{getValue() || "—"}</span> },
      { accessorKey: "name", header: "Name", cell: ({ getValue }) => <span className="font-semibold text-[var(--a-text-primary)]">{getValue()}</span> },
      { accessorKey: "email", header: "Email", cell: ({ getValue }) => <span className="text-[var(--a-text-muted)]">{getValue()}</span> },
      { accessorKey: "phone", header: "Mobile", cell: ({ getValue }) => getValue() || "—" },
      { id: "teams", header: "Teams", accessorFn: teamNames, cell: ({ getValue }) => <span className="line-clamp-1 max-w-[220px]">{getValue()}</span> },
      { accessorKey: "occupation", header: "Occupation", cell: ({ getValue }) => getValue() || "—" },
      { accessorKey: "city", header: "City", cell: ({ getValue }) => getValue() || "—" },
      { accessorKey: "created_at", header: "Submitted", cell: ({ getValue }) => new Date(getValue()).toLocaleDateString() },
      { accessorKey: "status", header: "Status", cell: ({ getValue }) => <StatusBadge status={getValue()} /> },
    ],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [categories]
  );

  // The rows the filters show (all pages), as a spreadsheet.
  const download = () => {
    const qs = new URLSearchParams({
      ...(search ? { search } : {}),
      ...(categoryFilter ? { category_id: categoryFilter } : {}),
      ...(statusFilter ? { status: statusFilter } : {}),
    }).toString();
    downloadAuthed(`/admin/volunteer-applications/export${qs ? `?${qs}` : ""}`, `volunteer-applications-${new Date().toISOString().slice(0, 10)}.csv`).catch((err) =>
      toast.error(err.message ?? "Download failed"),
    );
  };

  const toolbar = (
    <>
      <Select value={categoryFilter} onChange={(e) => handleFilterChange(setCategoryFilter)(e.target.value)} className="w-auto!">
        <option value="">All teams</option>
        {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
      </Select>
      <Select value={statusFilter} onChange={(e) => handleFilterChange(setStatusFilter)(e.target.value)} className="w-auto!">
        <option value="">All statuses</option>
        {STATUSES.map((s) => <option key={s} value={s}>{s.replace("_", " ")}</option>)}
      </Select>
      <Button as="button" variant="secondary" icon={Download} onClick={download}>
        Download CSV
      </Button>
    </>
  );

  const setStatus = async (status) => {
    try {
      const updated = await api.updateVolunteerApplicationStatus(active.id, status);
      setActive(updated);
      setApplications((prev) => prev.map((a) => (a.id === updated.id ? updated : a)));
    } catch (err) {
      toast.error(err.message ?? "Update failed");
    }
  };

  const handleDelete = async () => {
    try {
      await api.deleteVolunteerApplication(toDelete.id);
      toast.success("Application deleted");
      setActive(null);
      await loadApplications();
    } catch (err) {
      toast.error(err.message ?? "Delete failed");
    } finally {
      setToDelete(null);
    }
  };

  return (
    <div className="flex flex-col gap-6">
      <div>
        <h1 className="text-[24px] font-bold text-[var(--a-text-primary)]">Volunteer applications</h1>
        <p className="mt-1 text-[13.5px] text-[var(--a-text-muted)]">Every submission from the public volunteer form.</p>
      </div>

      <Card padded={false}>
        <div className="p-5 sm:p-6">
          <DataTable
            columns={columns}
            data={applications}
            searchPlaceholder="Search applications..."
            toolbar={toolbar}
            onRowClick={setActive}
            emptyIcon={HeartHandshake}
            emptyTitle={loading ? "Loading…" : "No applications yet"}
            manual
            enableSorting={false}
            pageCount={lastPage}
            pagination={pagination}
            onPaginationChange={setPagination}
            globalFilter={search}
            onGlobalFilterChange={handleSearchChange}
          />
        </div>
      </Card>

      <Modal open={!!active} onClose={() => setActive(null)} title={active?.name} description={active ? `${active.email} · ${active.phone || "no phone"}` : ""} size="lg">
        {active && (
          <div className="flex flex-col gap-5">
            <div className="flex flex-wrap items-center gap-2">
              <StatusBadge status={active.status} />
              {active.member_code && (active.member_id
                ? <Link to={`/admin/members/${active.member_id}`} className="text-[12px] font-semibold text-[var(--a-accent)] hover:underline">{active.member_code}</Link>
                : <span className="text-[12px] font-semibold text-[var(--a-text-primary)]">{active.member_code}</span>)}
              <span className="text-[12px] text-[var(--a-text-faint)]">· {new Date(active.created_at).toLocaleString()}</span>
            </div>

            <dl className="grid grid-cols-1 gap-x-6 gap-y-3 text-[13px] sm:grid-cols-2">
              {[
                ["Teams", teamNames(active)],
                ["Availability", active.availability],
                ["Occupation", active.occupation],
                ["City", active.city],
                ["Language", active.lang],
                ["Consent", active.consented_at ? `Given ${new Date(active.consented_at).toLocaleString()}` : "Not recorded (applied before the consent tick)"],
              ].map(([label, value]) => (
                <div key={label}>
                  <dt className="text-[11.5px] font-semibold tracking-wide text-[var(--a-text-faint)] uppercase">{label}</dt>
                  <dd className="mt-0.5 text-[var(--a-text-primary)]">{value || "—"}</dd>
                </div>
              ))}
            </dl>

            <p className="rounded-lg bg-[var(--a-bg-surface-2)] p-3.5 text-[13.5px] leading-relaxed text-[var(--a-text-primary)]">
              {active.notes || "No additional notes."}
            </p>

            <Field label="Status">
              <Select value={active.status} onChange={(e) => setStatus(e.target.value)} disabled={!canEdit}>
                {STATUSES.map((s) => <option key={s} value={s}>{s.replace("_", " ")}</option>)}
              </Select>
            </Field>

            <div className="flex flex-wrap items-center gap-2 border-t border-[var(--a-border)] pt-4">
              <Button
                as="button"
                size="sm"
                variant="danger-ghost"
                icon={Trash2}
                disabled={!canDelete}
                title={canDelete ? undefined : "You don't have permission to delete applications"}
                onClick={() => setToDelete(active)}
              >
                Delete
              </Button>
            </div>
          </div>
        )}
      </Modal>

      <ConfirmModal
        open={!!toDelete}
        onClose={() => setToDelete(null)}
        title={`Delete application from "${toDelete?.name}"?`}
        onConfirm={handleDelete}
      />
    </div>
  );
}
