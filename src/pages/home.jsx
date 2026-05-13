import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  MagnifyingGlassIcon, Cog8ToothIcon, PlusIcon,
  ListBulletIcon, DocumentTextIcon,
  Squares2X2Icon, TagIcon, InboxArrowDownIcon
} from '@heroicons/react/24/outline';
import Logo from '../assets/noternal-logo.png'
import { FunnelIcon } from '@heroicons/react/24/solid';
import { useTheme } from '../contexts/theme-context';
import { FilterMenu } from "../components/filter";
import { useLayout } from '../contexts/layout-context';
import { SettingsMenu } from "../components/setting";
import { ProfileMenu } from "../components/profile";
import NoteForm from '../components/note';
import {
  createLabelApi,
  createNote,
  deleteLabelApi,
  deleteNoteApi,
  fetchCurrentUser,
  getAllNotes,
  getCurrentUser,
  getLabelRecords,
  lockNoteApi,
  normalizeEmail,
  renameLabelApi,
  resendActivationEmail,
  shareNoteApi,
  unlockNoteApi,
  updateNoteApi,
} from '../utils/storage';

function NoternalApp() {
  const navigate = useNavigate();
  const { isDarkMode } = useTheme();
  const [activeMenu, setActiveMenu] = useState(null);
  const [activeView, setActiveView] = useState('notes');
  const [currentUser, setCurrentUserState] = useState(() => getCurrentUser());
  const [noteForms, setNoteForms] = useState([]);
  const [labels, setLabels] = useState([]);
  const [labelRecords, setLabelRecords] = useState([]);
  const [labelDraft, setLabelDraft] = useState('');
  const [editingLabel, setEditingLabel] = useState(null);
  const [editingLabelValue, setEditingLabelValue] = useState('');
  const [activeFilters, setActiveFilters] = useState([]);
  const [searchQuery, setSearchQuery] = useState('');
  const [loadError, setLoadError] = useState('');
  const [activationNotice, setActivationNotice] = useState('');
  const { viewMode, toggleViewMode } = useLayout();
  const saveTimers = useRef(new Map());
  const pendingUpdates = useRef(new Map());

  const refreshLabels = useCallback(async () => {
    const records = await getLabelRecords();
    setLabelRecords(records);
    setLabels(records.map(label => label.name));
  }, []);

  const refreshNotes = useCallback(async () => {
    setNoteForms(await getAllNotes());
  }, []);

  useEffect(() => {
    let cancelled = false;
    const timers = saveTimers.current;

    const loadWorkspace = async () => {
      try {
        const user = await fetchCurrentUser();
        if (cancelled) return;
        setCurrentUserState(user);
        await Promise.all([refreshNotes(), refreshLabels()]);
      } catch (err) {
        if (cancelled) return;
        setLoadError(err.message || 'Unable to load workspace.');
        navigate('/login');
      }
    };

    loadWorkspace();

    return () => {
      cancelled = true;
      for (const timer of timers.values()) clearTimeout(timer);
    };
  }, [navigate, refreshLabels, refreshNotes]);

  const scheduleNoteSave = (id, updates) => {
    const allowed = {};
    if ('title' in updates) allowed.title = updates.title;
    if ('content' in updates) allowed.content = updates.content;
    if ('labels' in updates) allowed.labels = updates.labels;
    if ('image' in updates) allowed.image = updates.image;
    if ('pinned' in updates) allowed.pinned = updates.pinned;

    if (Object.keys(allowed).length === 0) return;

    pendingUpdates.current.set(id, {
      ...(pendingUpdates.current.get(id) || {}),
      ...allowed,
    });

    if (saveTimers.current.has(id)) {
      clearTimeout(saveTimers.current.get(id));
    }

    saveTimers.current.set(id, setTimeout(async () => {
      const payload = pendingUpdates.current.get(id);
      pendingUpdates.current.delete(id);
      saveTimers.current.delete(id);

      try {
        const savedNote = await updateNoteApi(id, payload);
        setNoteForms(prev => prev.map(note => (
          note.id === id ? { ...savedNote, isNew: note.isNew && !('isNew' in payload) } : note
        )));
        if (payload.labels) await refreshLabels();
      } catch (err) {
        setLoadError(err.message || 'Unable to auto-save note.');
      }
    }, 350));
  };

  const deleteNote = async (id) => {
    setNoteForms(prev => prev.filter(note => note.id !== id));
    try {
      await deleteNoteApi(id);
    } catch (err) {
      setLoadError(err.message || 'Unable to delete note.');
      await refreshNotes();
    }
  };

  const toggleMenu = (menuName) => {
    setActiveMenu(prev => prev === menuName ? null : menuName);
  };

  const addNoteForm = async () => {
    try {
      const note = await createNote({ title: '', content: '' });
      setNoteForms(prev => [{ ...note, isNew: true }, ...prev]);
      setActiveView('notes');
      setActiveMenu(null);
    } catch (err) {
      setLoadError(err.message || 'Unable to create note.');
    }
  };

  const updateNote = (id, updates) => {
    setNoteForms(prev => prev.map(note =>
      note.id === id ? { ...note, ...updates } : note
    ));
    scheduleNoteSave(id, updates);
  };

  const lockNote = async (id, password, confirmPassword) => {
    try {
      const note = await lockNoteApi(id, password, confirmPassword);
      setNoteForms(prev => prev.map(item => item.id === id ? note : item));
      return '';
    } catch (err) {
      return err.message || 'Unable to lock note.';
    }
  };

  const unlockNote = async (id, password) => {
    try {
      const note = await unlockNoteApi(id, password);
      setNoteForms(prev => prev.map(item => item.id === id ? note : item));
      return '';
    } catch (err) {
      return err.message || 'Passcode is incorrect.';
    }
  };

  const toggleFilter = (label) => {
    setActiveFilters(prev =>
      prev.includes(label)
        ? prev.filter(l => l !== label)
        : [...prev, label]
    );
  };

  const addGlobalLabel = async (label) => {
    const trimmedLabel = label.trim();
    if (!trimmedLabel) return;

    setLabels(prev => prev.includes(trimmedLabel) ? prev : [...prev, trimmedLabel]);
    try {
      await createLabelApi(trimmedLabel);
      await refreshLabels();
    } catch (err) {
      setLoadError(err.message || 'Unable to create label.');
    }
  };

  const createLabel = async (e) => {
    e.preventDefault();
    await addGlobalLabel(labelDraft);
    setLabelDraft('');
  };

  const renameLabel = async (oldLabel) => {
    const nextLabel = editingLabelValue.trim();
    if (!nextLabel || nextLabel === oldLabel) {
      setEditingLabel(null);
      return;
    }

    const record = labelRecords.find(label => label.name === oldLabel);
    setLabels(prev => prev.map(label => label === oldLabel ? nextLabel : label));
    setActiveFilters(prev => prev.map(label => label === oldLabel ? nextLabel : label));
    setNoteForms(prev => prev.map(note => ({
      ...note,
      labels: (note.labels || []).map(label => label === oldLabel ? nextLabel : label),
    })));
    setEditingLabel(null);

    try {
      if (record) await renameLabelApi(record.id, nextLabel);
      await refreshLabels();
      await refreshNotes();
    } catch (err) {
      setLoadError(err.message || 'Unable to rename label.');
    }
  };

  const removeGlobalLabel = async (labelToRemove) => {
    const record = labelRecords.find(label => label.name === labelToRemove);
    setLabels(prev => prev.filter(label => label !== labelToRemove));
    setActiveFilters(prev => prev.filter(label => label !== labelToRemove));

    try {
      if (record) await deleteLabelApi(record.id);
      await refreshLabels();
    } catch (err) {
      setLoadError(err.message || 'Unable to delete label.');
    }
  };

  const shareNote = async (id, email) => {
    const recipientEmail = normalizeEmail(email);

    try {
      const result = await shareNoteApi(id, recipientEmail);
      setNoteForms(prev => prev.map(note => note.id === id ? result.note : note));
      return '';
    } catch (err) {
      return err.message || 'Enter another registered user email to share this note.';
    }
  };

  const resendActivation = async () => {
    if (!currentUser?.email) return;

    try {
      const result = await resendActivationEmail(currentUser.email);
      setActivationNotice(result.activationEmailSent
        ? 'Activation email sent. Please check your inbox.'
        : result.activationMailError || 'Activation link generated. Check the backend mail preview log.');
    } catch (err) {
      setActivationNotice(err.message || 'Unable to resend activation email.');
    }
  };

  const refreshActivationStatus = async () => {
    try {
      const user = await fetchCurrentUser();
      setCurrentUserState(user);
      setActivationNotice(user.activationPending ? 'Your account is still unverified.' : 'Your account is verified.');
    } catch (err) {
      setActivationNotice(err.message || 'Unable to refresh activation status.');
    }
  };

  const displayedNotes = useMemo(() => {
    const normalizedSearch = searchQuery.trim().toLowerCase();
    const sourceNotes = activeView === 'shared'
      ? noteForms.filter(note => note.received || (note.sharedWith || []).length > 0)
      : noteForms.filter(note => !note.received);

    return sourceNotes.filter(note => {
      const matchesFilters = activeFilters.length === 0 || (
        activeFilters.some(filter => (note.labels || []).includes(filter))
      );
      const searchText = `${note.title || ''} ${note.content || ''}`.toLowerCase();
      const matchesSearch = normalizedSearch === '' || searchText.includes(normalizedSearch);

      return matchesFilters && matchesSearch;
    }).sort((a, b) => {
      const pinCompare = Number(Boolean(b.pinned)) - Number(Boolean(a.pinned));
      if (pinCompare !== 0) return pinCompare;
      return new Date(b.pinnedAt || b.updatedAt || b.createdAt || 0) - new Date(a.pinnedAt || a.updatedAt || a.createdAt || 0);
    });
  }, [noteForms, activeFilters, searchQuery, activeView]);

  const sidebarButtonClass = (viewName) => `
    group flex h-12 w-12 items-center overflow-hidden rounded-xl bg-[#d2d2d2] px-3 text-gray-500 shadow-sm transition-all duration-300
    hover:w-48 hover:bg-[#5d3fd3] hover:text-white dark:bg-[#1d1d1b] dark:text-purple-400 dark:hover:bg-[#5d3fd3] dark:hover:text-white
    ${activeView === viewName ? 'w-48 bg-[#5d3fd3] text-white dark:bg-[#5d3fd3] dark:text-white' : ''}
  `;

  const sidebarLabelClass = (viewName) =>
    `ml-3 whitespace-nowrap font-semibold transition-opacity ${activeView === viewName ? 'opacity-100' : 'opacity-0 group-hover:opacity-100'}`;

  const renderLabelManager = () => (
    <section className="col-span-full w-full max-w-3xl rounded-lg border border-[#cabfff] bg-white p-6 shadow-sm dark:border-[#616ebe] dark:bg-[#1f2025]">
      <h2 className="text-2xl font-bold text-[#3a2a7a] dark:text-gray-100">Labels</h2>
      <form onSubmit={createLabel} className="mt-5 flex gap-3">
        <input
          value={labelDraft}
          onChange={(e) => setLabelDraft(e.target.value)}
          placeholder="New label..."
          className="min-w-0 flex-1 rounded-lg border border-gray-200 bg-white px-4 py-2 text-gray-900 outline-none focus:ring-2 focus:ring-[#5d3fd3] dark:border-gray-700 dark:bg-[#2b2d36] dark:text-white"
        />
        <button type="submit" className="rounded-lg bg-[#5d3fd3] px-5 py-2 font-semibold text-white hover:bg-[#4a32a8]">
          Add
        </button>
      </form>

      <div className="mt-6 flex flex-col gap-3">
        {labels.length === 0 ? (
          <p className="text-sm text-gray-500 dark:text-gray-400">No labels created yet.</p>
        ) : (
          labels.map(label => (
            <div key={label} className="flex items-center gap-3 rounded-lg bg-[#f6f2ff] p-3 dark:bg-[#2b2d36]">
              {editingLabel === label ? (
                <input
                  autoFocus
                  value={editingLabelValue}
                  onChange={(e) => setEditingLabelValue(e.target.value)}
                  onBlur={() => renameLabel(label)}
                  onKeyDown={(e) => e.key === 'Enter' && renameLabel(label)}
                  className="min-w-0 flex-1 rounded-lg bg-white px-3 py-2 text-gray-900 outline-none focus:ring-2 focus:ring-[#5d3fd3] dark:bg-[#1f2128] dark:text-white"
                />
              ) : (
                <span className="min-w-0 flex-1 text-gray-800 dark:text-gray-200">{label}</span>
              )}
              <button
                onClick={() => {
                  setEditingLabel(label);
                  setEditingLabelValue(label);
                }}
                className="rounded-lg px-3 py-1 text-sm font-semibold text-[#5d3fd3] hover:bg-[#5d3fd3]/10"
              >
                Edit
              </button>
              <button
                onClick={() => removeGlobalLabel(label)}
                className="rounded-lg px-3 py-1 text-sm font-semibold text-red-500 hover:bg-red-500/10"
              >
                Delete
              </button>
            </div>
          ))
        )}
      </div>
    </section>
  );

  return (
    <div className={isDarkMode ? "dark" : ""}>
      <main className="h-screen bg-white dark:bg-[#1f2025] flex flex-col font-sans relative transition-colors duration-300 overflow-hidden">
        <header className="h-16 bg-gradient-to-r from-[#d9cbff] to-[#f6f2ff] dark:from-[#2e1a4d] dark:to-[#1f2128] flex items-center justify-between px-6 border-b border-gray-100 dark:border-gray-800 relative z-40">
          <div className="flex items-center gap-2">
            <img src={Logo} alt="App logo" style={{ width: '150px' }}/>
            {currentUser?.activationPending && (
              <span className="hidden rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-700 md:inline-flex">
                Account unverified
              </span>
            )}
          </div>

          <div className="flex-1 max-w-xl mx-8 relative">
            <input
              type="text"
              placeholder="Search for notes"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              className="w-full h-10 pl-12 pr-4 rounded-xl bg-white/70 backdrop-blur-md dark:bg-[#2b2d36] border border-gray-200 dark:border-gray-700 text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500 focus:bg-white dark:focus:bg-[#343742] focus:outline-none transition-all"
            />
            <MagnifyingGlassIcon className="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400" />
          </div>

          <div className="flex items-center gap-5 relative">
            <button
              onClick={() => toggleMenu('settings')}
              className={`p-1.5 rounded-lg transition-colors ${activeMenu === 'settings' ? 'bg-[#5d3fd3]/20 text-[#5d3fd3]' : 'text-[#3a2a7a] dark:text-gray-300 hover:bg-[#5d3fd3]/10'}`}
            >
              <Cog8ToothIcon className="w-6 h-6" />
            </button>

            <button onClick={() => toggleMenu('profile')} className="relative">
              <img
                src={currentUser?.avatar || 'https://randomuser.me/api/portraits/women/44.jpg'}
                alt="User"
                className={`w-10 h-10 rounded-full border-2 transition-all ${activeMenu === 'profile' ? 'border-[#5d3fd3] scale-110' : 'border-white dark:border-gray-600'}`}
              />
            </button>

            {activeMenu === 'settings' && <SettingsMenu />}
            {activeMenu === 'profile' && (
              <ProfileMenu
                user={currentUser}
                onUserUpdate={setCurrentUserState}
              />
            )}
          </div>
        </header>

        {loadError && (
          <div className="bg-red-50 px-6 py-2 text-sm font-semibold text-red-600 dark:bg-red-950/40 dark:text-red-200">
            {loadError}
          </div>
        )}

        {currentUser?.activationPending && (
          <div className="flex flex-col gap-3 border-b border-amber-200 bg-amber-50 px-6 py-3 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/50 dark:text-amber-100 md:flex-row md:items-center md:justify-between">
            <div>
              <strong>Your account is unverified.</strong> Check your email and click the activation link. You can keep using Noternal, but unverified accounts cannot receive shared notes.
              {activationNotice && <span className="ml-1 font-semibold">{activationNotice}</span>}
            </div>
            <div className="flex shrink-0 gap-2">
              <button onClick={resendActivation} className="rounded-full bg-amber-600 px-4 py-1.5 font-semibold text-white hover:bg-amber-700">
                Resend email
              </button>
              <button onClick={refreshActivationStatus} className="rounded-full bg-white px-4 py-1.5 font-semibold text-amber-800 hover:bg-amber-100 dark:bg-amber-900 dark:text-amber-50 dark:hover:bg-amber-800">
                Refresh status
              </button>
            </div>
          </div>
        )}

        <div className="flex-1 flex overflow-hidden">
          <aside className="w-60 pt-6 pl-4 flex flex-col items-start gap-6">
            <button onClick={() => setActiveView('notes')} className={sidebarButtonClass('notes')}>
              <DocumentTextIcon className="h-7 w-7 shrink-0" />
              <span className={sidebarLabelClass('notes')}>Notes</span>
            </button>
            <button onClick={() => setActiveView('shared')} className={sidebarButtonClass('shared')}>
              <InboxArrowDownIcon className="h-7 w-7 shrink-0" />
              <span className={sidebarLabelClass('shared')}>Mailbox</span>
            </button>
            <button onClick={() => setActiveView('labels')} className={sidebarButtonClass('labels')}>
              <TagIcon className="h-7 w-7 shrink-0" />
              <span className={sidebarLabelClass('labels')}>Labels</span>
            </button>
          </aside>

          <main className={`
            flex-1 p-6 items-start overflow-y-auto custom-scrollbar transition-all duration-500
            ${viewMode === 'grid'
              ? 'grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3'
              : 'flex w-full max-w-4xl flex-col gap-4 mx-auto'}
          `}>
            {activeView === 'labels' ? renderLabelManager() : displayedNotes.map(note => (
                <NoteForm
                  key={note.id}
                  note={note}
                  availableLabels={labels}
                  readOnly={note.received && note.permission !== 'edit'}
                  onAddGlobalLabel={addGlobalLabel}
                  onShareNote={shareNote}
                  onLockNote={lockNote}
                  onUnlockNote={unlockNote}
                  onUpdateNote={updateNote}
                  onDelete={() => deleteNote(note.id)}
                />
              ))}
          </main>

          <div className="w-24 pt-6 flex flex-col items-center gap-5 relative flex-shrink-0">
            <button onClick={addNoteForm} className="w-16 h-16 bg-[#5d3fd3] rounded-full text-white shadow-xl flex items-center justify-center hover:bg-[#4a32a8] transition-all">
              <PlusIcon className="w-8 h-8 stroke-2" />
            </button>

            <button
              onClick={toggleViewMode}
              className="w-16 h-16 bg-[#5d3fd3] rounded-full text-white shadow-xl flex items-center justify-center hover:bg-[#4a32a8] transition-all"
            >
              {viewMode === 'grid' ? (
                <ListBulletIcon className="w-8 h-8" />
              ) : (
                <Squares2X2Icon className="w-8 h-8" />
              )}
            </button>

            <div className="relative">
              <button
                onClick={() => toggleMenu('filter')}
                className={`w-16 h-16 rounded-full text-white shadow-xl flex items-center justify-center transition-all ${activeMenu === 'filter' ? 'bg-[#4a32a8]' : 'bg-[#5d3fd3] hover:bg-[#4a32a8]'}`}
              >
                <FunnelIcon className="w-7 h-7" />
              </button>
              {activeMenu === 'filter' && (
                <FilterMenu
                  availableLabels={labels}
                  activeFilters={activeFilters}
                  toggleFilter={toggleFilter}
                />
              )}
            </div>
          </div>
        </div>
      </main>
    </div>
  );
}

export default NoternalApp;
